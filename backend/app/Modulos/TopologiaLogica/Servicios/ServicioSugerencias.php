<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Modelos\Vlan;

/**
 * Sugerencias de direccionamiento (RF-24): la subred según la VLAN de la interfaz o del puerto
 * del switch al que está cableada, y la siguiente IP libre fuera de los rangos DHCP (RN-47).
 */
class ServicioSugerencias
{
    private const MAXIMO = 65536;

    public function __construct(private ServicioEnlaces $enlaces) {}

    /** @return array{vlan: array|null, subred: array|null, direccion: string|null, motivo: string} */
    public function sugerir(Interfaz $interfaz, ?Subred $elegida = null): array
    {
        [$vlan, $motivo] = $this->vlanDe($interfaz);
        $subred = $elegida ?? ($vlan ? Subred::where('vlan_id', $vlan->id)->orderBy('red')->first() : null);
        if (! $subred) {
            return [
                'vlan' => $this->vlanCorta($vlan),
                'subred' => null,
                'direccion' => null,
                'motivo' => $vlan ? "{$motivo}, pero la VLAN {$vlan->numero} no tiene subredes." : 'No se pudo deducir la VLAN: elija la subred.',
            ];
        }
        $direccion = $this->siguienteLibre($subred);

        return [
            'vlan' => $this->vlanCorta($vlan ?? $subred->vlan),
            'subred' => ['id' => $subred->id, 'red' => $subred->red],
            'direccion' => $direccion,
            'motivo' => ($elegida ? "Subred elegida {$subred->red}" : "{$motivo}: subred {$subred->red}")
                .($direccion ? '; primera dirección libre fuera del DHCP.' : '; no quedan direcciones libres fuera del DHCP.'),
        ];
    }

    /**
     * VLAN propia de la interfaz o, si no tiene, la del puerto al que llega su cable.
     *
     * @return array{0: Vlan|null, 1: string}
     */
    public function vlanDe(Interfaz $interfaz): array
    {
        if ($id = $interfaz->vlanPropiaId()) {
            $vlan = Vlan::find($id);

            return [$vlan, "La interfaz {$interfaz->nombre} es de la VLAN {$vlan->numero}"];
        }
        $remoto = $interfaz->clase === 'fisica' ? $this->enlaces->remoto($interfaz) : null;
        $id = $remoto ? ($remoto->vlanPropiaId() ?? $remoto->vlan_nativa_id) : null;
        if (! $id) {
            return [null, ''];
        }
        $vlan = Vlan::find($id);

        return [$vlan, "Conectada a {$remoto->dispositivo->nombre} {$remoto->nombre}, VLAN {$vlan->numero}"];
    }

    /** Primera dirección asignable que no es la puerta de enlace, no está en un rango DHCP ni está usada. */
    public function siguienteLibre(Subred $subred): ?string
    {
        [$desde, $hasta] = Ipv4::asignables(Ipv4::cidr($subred->red));
        $usadas = AsignacionIp::where('dominio_direccionamiento_id', $subred->dominio_direccionamiento_id)
            ->whereNotNull('direccion')->whereRaw('direccion << ?::cidr', [$subred->red])->pluck('direccion')
            ->mapWithKeys(fn ($ip) => [Ipv4::aEntero($ip) => true]);
        $puerta = Ipv4::aEntero($subred->puerta_enlace);
        $rangos = $subred->rangos->map(fn ($r) => [Ipv4::aEntero($r->ip_inicio), Ipv4::aEntero($r->ip_fin)]);

        for ($ip = $desde, $n = 0; $ip <= $hasta && $n < self::MAXIMO; $ip++, $n++) {
            $rango = $rangos->first(fn ($r) => $ip >= $r[0] && $ip <= $r[1]);
            if ($rango) {
                $ip = $rango[1];

                continue;
            }
            if ($ip !== $puerta && ! isset($usadas[$ip])) {
                return Ipv4::aTexto($ip);
            }
        }

        return null;
    }

    private function vlanCorta(?Vlan $v): ?array
    {
        return $v ? ['id' => $v->id, 'numero' => $v->numero, 'nombre' => $v->nombre] : null;
    }
}
