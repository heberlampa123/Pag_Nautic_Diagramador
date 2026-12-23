<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use Illuminate\Support\Facades\DB;

/**
 * Alertas de direccionamiento (RF-24): IP duplicadas, fuera de su subred, fijas dentro del DHCP
 * o de otra VLAN que su puerto; subredes superpuestas; y enlaces con VLAN distinta en cada extremo.
 * Las reglas impiden casi todas al guardar; las alertas revisan lo que quedó por importaciones o cambios.
 */
class ServicioAlertas
{
    public function __construct(private ServicioSugerencias $sugerencias, private ServicioEnlaces $enlaces) {}

    /** @return list<array{tipo: string, mensaje: string, dispositivos: list<array{id: int, nombre: string}>}> */
    public function alertas(?int $dispositivoId = null): array
    {
        return [
            ...$this->duplicadas($dispositivoId),
            ...$this->fueraDeSubred($dispositivoId),
            ...$this->fijasEnDhcp($dispositivoId),
            ...$this->deOtraVlan($dispositivoId),
            ...($dispositivoId ? [] : $this->superpuestas()),
            ...$this->enlacesDistintos($dispositivoId),
        ];
    }

    private function duplicadas(?int $dispositivoId): array
    {
        $grupos = AsignacionIp::select('dominio_direccionamiento_id', 'direccion')->whereNotNull('direccion')
            ->groupBy('dominio_direccionamiento_id', 'direccion')->havingRaw('count(*) > 1')->get();

        return $grupos->map(function ($g) {
            $todas = AsignacionIp::where('dominio_direccionamiento_id', $g->dominio_direccionamiento_id)->where('direccion', $g->direccion)
                ->with('interfaz.dispositivo')->get();

            return $this->alerta('ip_duplicada', "La IP {$g->direccion} está repetida en ".$todas->count().' interfaces.', $todas);
        })->filter(fn ($a) => $this->incluye($a, $dispositivoId))->values()->all();
    }

    private function fueraDeSubred(?int $dispositivoId): array
    {
        return $this->asignaciones($dispositivoId)->whereRaw('NOT (asignaciones_ip.direccion << (SELECT red FROM subredes WHERE subredes.id = asignaciones_ip.subred_id))')
            ->get()->map(fn (AsignacionIp $a) => $this->alerta('ip_fuera_de_subred', "La IP {$a->direccion} de {$this->donde($a)} no pertenece a su subred {$a->subred->red}.", [$a]))
            ->all();
    }

    private function fijasEnDhcp(?int $dispositivoId): array
    {
        return $this->asignaciones($dispositivoId)->where('modo', 'estatica')
            ->whereExists(fn ($q) => $q->from('rangos_dhcp')->whereColumn('rangos_dhcp.subred_id', 'asignaciones_ip.subred_id')
                ->whereRaw('asignaciones_ip.direccion BETWEEN rangos_dhcp.ip_inicio AND rangos_dhcp.ip_fin'))
            ->get()->map(fn (AsignacionIp $a) => $this->alerta('ip_en_dhcp', "La IP estática {$a->direccion} de {$this->donde($a)} está dentro del rango DHCP: el servidor podría entregarla a otro equipo.", [$a]))
            ->all();
    }

    /** La subred de la IP es de una VLAN y la interfaz (o el puerto al que llega) de otra. */
    private function deOtraVlan(?int $dispositivoId): array
    {
        $alertas = [];
        $consulta = AsignacionIp::with('interfaz.dispositivo', 'subred.vlan')
            ->whereHas('subred', fn ($q) => $q->whereNotNull('vlan_id'))
            ->when($dispositivoId, fn ($q) => $q->whereHas('interfaz', fn ($i) => $i->where('dispositivo_id', $dispositivoId)));
        foreach ($consulta->get() as $a) {
            [$vlan] = $this->sugerencias->vlanDe($a->interfaz);
            if ($vlan && $vlan->id !== $a->subred->vlan_id) {
                $alertas[] = $this->alerta('ip_otra_vlan', 'La IP '.($a->direccion ?? 'dinámica')." de {$this->donde($a)} es de la VLAN {$a->subred->vlan->numero}, pero la interfaz está en la VLAN {$vlan->numero}.", [$a]);
            }
        }

        return $alertas;
    }

    private function superpuestas(): array
    {
        return collect(DB::select(<<<'SQL'
            SELECT a.red AS a, b.red AS b, d.nombre AS dominio FROM subredes a
            JOIN subredes b ON a.dominio_direccionamiento_id = b.dominio_direccionamiento_id AND a.id < b.id AND a.red && b.red
            JOIN dominios_direccionamiento d ON d.id = a.dominio_direccionamiento_id
            SQL))->map(fn ($f) => ['tipo' => 'subredes_superpuestas', 'mensaje' => "Las subredes {$f->a} y {$f->b} se superponen en el dominio {$f->dominio}.", 'dispositivos' => []])->all();
    }

    /** Puertos de acceso o troncales cableados entre sí con VLAN que no coinciden. */
    private function enlacesDistintos(?int $dispositivoId): array
    {
        $alertas = [];
        $vistos = [];
        $puertos = Interfaz::whereNotNull('modo_puerto')->where('clase', 'fisica')->with('dispositivo', 'vlansPermitidas', 'vlanAcceso')
            ->when($dispositivoId, fn ($q) => $q->where('dispositivo_id', $dispositivoId))->get();
        foreach ($puertos as $p) {
            $r = $this->enlaces->remoto($p);
            if (! $r || ! $r->modo_puerto || isset($vistos[$r->id])) {
                continue;
            }
            $vistos[$p->id] = true;
            $texto = "{$p->dispositivo->nombre} {$p->nombre} y {$r->dispositivo->nombre} {$r->nombre}";
            $problema = match (true) {
                $p->modo_puerto === 'acceso' && $r->modo_puerto === 'acceso' && $p->vlan_acceso_id !== $r->vlan_acceso_id => 'están en VLAN de acceso distintas',
                $p->modo_puerto !== $r->modo_puerto => 'tienen un extremo en acceso y el otro en troncal',
                $p->modo_puerto === 'troncal' && $p->vlan_nativa_id !== $r->vlan_nativa_id => 'tienen VLAN nativas distintas',
                $p->modo_puerto === 'troncal' && $p->vlansPermitidas->pluck('id')->sort()->values()->all() !== $r->vlansPermitidas()->pluck('vlans.id')->sort()->values()->all() => 'transportan VLAN distintas',
                default => null,
            };
            if ($problema) {
                $alertas[] = ['tipo' => 'enlace_vlan_distinta', 'mensaje' => "El enlace entre {$texto} {$problema}.", 'dispositivos' => [
                    ['id' => $p->dispositivo->id, 'nombre' => $p->dispositivo->nombre], ['id' => $r->dispositivo->id, 'nombre' => $r->dispositivo->nombre],
                ]];
            }
        }

        return $alertas;
    }

    private function asignaciones(?int $dispositivoId)
    {
        return AsignacionIp::whereNotNull('direccion')->with('interfaz.dispositivo', 'subred')
            ->when($dispositivoId, fn ($q) => $q->whereHas('interfaz', fn ($i) => $i->where('dispositivo_id', $dispositivoId)));
    }

    private function donde(AsignacionIp $a): string
    {
        return "{$a->interfaz->dispositivo->nombre} ({$a->interfaz->nombre})";
    }

    private function alerta(string $tipo, string $mensaje, iterable $asignaciones): array
    {
        return ['tipo' => $tipo, 'mensaje' => $mensaje, 'dispositivos' => collect($asignaciones)
            ->map(fn (AsignacionIp $a) => ['id' => $a->interfaz->dispositivo->id, 'nombre' => $a->interfaz->dispositivo->nombre])
            ->unique('id')->values()->all()];
    }

    private function incluye(array $alerta, ?int $dispositivoId): bool
    {
        return ! $dispositivoId || collect($alerta['dispositivos'])->contains('id', $dispositivoId);
    }
}
