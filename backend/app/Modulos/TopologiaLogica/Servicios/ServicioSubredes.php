<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaLogica\Modelos\Subred;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Subredes y sus rangos DHCP (RF-22, RF-52). La puerta de enlace es de la subred (RN-09)
 * y dos subredes del mismo dominio no se superponen (RN-35).
 */
class ServicioSubredes
{
    /**
     * @param  array{dominio_direccionamiento_id?: int, vlan_id?: int|null, red: string, puerta_enlace?: string|null,
     *     descripcion?: string|null, rangos?: list<array{ip_inicio: string, ip_fin: string, servidor_dispositivo_id?: int|null}>}  $datos
     */
    public function guardar(array $datos, ?Subred $subred = null): Subred
    {
        $dominio = $subred?->dominio_direccionamiento_id ?? $datos['dominio_direccionamiento_id'];
        $cidr = Ipv4::cidr($datos['red']);
        if (! $cidr) {
            $this->rechazar('red', 'Escriba la red como 192.168.10.0/24.');
        }
        if ($cidr['prefijo'] < 8) {
            $this->rechazar('red', 'El prefijo va de /8 a /32.');
        }
        $red = Ipv4::aTexto($cidr['red']).'/'.$cidr['prefijo'];
        if (! $cidr['es_red']) {
            $this->rechazar('red', "Use la dirección de red: {$red}.");
        }

        $choca = Subred::where('dominio_direccionamiento_id', $dominio)->when($subred, fn ($q) => $q->whereKeyNot($subred->id))
            ->whereRaw('red && ?::cidr', [$red])->value('red');
        if ($choca) {
            $this->rechazar('red', "Se superpone con la subred {$choca} del mismo dominio.");
        }

        $puerta = $datos['puerta_enlace'] ?? null;
        if ($puerta !== null && ! Ipv4::esAsignable($cidr, Ipv4::aEntero($puerta) ?? -1)) {
            $this->rechazar('puerta_enlace', "La puerta de enlace debe ser una dirección asignable de {$red}.");
        }
        $rangos = $this->validarRangos($datos['rangos'] ?? [], $cidr, $puerta);

        if ($subred && $subred->asignaciones()->whereNotNull('direccion')->whereRaw('NOT (direccion << ?::cidr)', [$red])->exists()) {
            $this->rechazar('red', 'Hay direcciones asignadas que quedarían fuera de la nueva red.');
        }

        return DB::transaction(function () use ($datos, $subred, $dominio, $red, $puerta, $rangos) {
            $subred ??= new Subred(['dominio_direccionamiento_id' => $dominio]);
            $subred->fill([
                'vlan_id' => $datos['vlan_id'] ?? null,
                'red' => $red,
                'puerta_enlace' => $puerta,
                'descripcion' => $datos['descripcion'] ?? null,
            ])->save();
            // Sin rangos en los datos se conservan los que tenía, si la red sigue siendo la misma.
            if (isset($datos['rangos']) || $subred->wasChanged('red')) {
                $subred->rangos()->delete();
            }
            foreach ($rangos as $rango) {
                $subred->rangos()->create($rango);
            }

            return $this->conUso($subred->refresh());
        });
    }

    public function eliminar(Subred $subred): void
    {
        if ($n = $subred->reservas()->count()) {
            $this->rechazar('subred', "La red {$subred->red} tiene ".($n === 1 ? '1 IP reservada: quítela' : "{$n} IP reservadas: quítelas").' primero.');
        }
        if ($subred->asignaciones()->exists()) {
            $this->rechazar('subred', "La subred {$subred->red} tiene direcciones asignadas y no puede eliminarse.");
        }
        DB::transaction(function () use ($subred) {
            $subred->rangos()->delete();
            $subred->delete();
        });
    }

    public function conUso(Subred $subred): Subred
    {
        return $subred->load(['dominio', 'vlan', 'rangos.servidor'])
            ->loadCount(['asignaciones as usadas_count' => fn ($q) => $q->where('modo', '!=', 'dinamica'), 'asignaciones as dinamicas_count' => fn ($q) => $q->where('modo', 'dinamica')]);
    }

    /** Dentro de la red, de menor a mayor, sin cruzarse ni incluir la puerta de enlace. */
    private function validarRangos(array $rangos, array $cidr, ?string $puerta): array
    {
        $limpios = [];
        foreach ($rangos as $i => $r) {
            $inicio = Ipv4::aEntero($r['ip_inicio']);
            $fin = Ipv4::aEntero($r['ip_fin']);
            if ($inicio === null || $fin === null || ! Ipv4::esAsignable($cidr, $inicio) || ! Ipv4::esAsignable($cidr, $fin)) {
                $this->rechazar("rangos.{$i}", 'El rango DHCP debe estar dentro de la subred.');
            }
            if ($inicio > $fin) {
                $this->rechazar("rangos.{$i}", 'La primera dirección del rango debe ser menor que la última.');
            }
            $gw = Ipv4::aEntero($puerta);
            if ($gw !== null && $gw >= $inicio && $gw <= $fin) {
                $this->rechazar("rangos.{$i}", 'El rango DHCP no puede incluir la puerta de enlace.');
            }
            foreach ($limpios as $otro) {
                if ($inicio <= $otro['fin'] && $fin >= $otro['inicio']) {
                    $this->rechazar("rangos.{$i}", 'Los rangos DHCP se cruzan entre sí.');
                }
            }
            $limpios[] = ['inicio' => $inicio, 'fin' => $fin, 'servidor' => $r['servidor_dispositivo_id'] ?? null];
        }

        return array_map(fn ($r) => [
            'ip_inicio' => Ipv4::aTexto($r['inicio']), 'ip_fin' => Ipv4::aTexto($r['fin']), 'servidor_dispositivo_id' => $r['servidor'],
        ], $limpios);
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
