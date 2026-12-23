<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Modelos\Vlan;

/**
 * Tabla institucional de VLAN y subredes (RF-47): dominio, VLAN, subred, puerta de enlace,
 * direcciones usadas y libres, y los ambientes donde se usa cada una.
 */
class ServicioTablaInstitucional
{
    public function __construct(private ServicioEnlaces $enlaces) {}

    /** @return list<array<string, mixed>> */
    public function filas(?int $dominioId = null): array
    {
        $subredes = Subred::with('dominio', 'vlan', 'rangos')
            ->withCount(['asignaciones as usadas_count' => fn ($q) => $q->where('modo', '!=', 'dinamica'), 'asignaciones as dinamicas_count' => fn ($q) => $q->where('modo', 'dinamica')])
            ->when($dominioId, fn ($q, $id) => $q->where('dominio_direccionamiento_id', $id))->get();
        $vlansSinSubred = Vlan::with('dominio')->doesntHave('subredes')
            ->when($dominioId, fn ($q, $id) => $q->where('dominio_direccionamiento_id', $id))->get();

        $filas = $subredes->map(fn (Subred $s) => $this->fila($s->dominio, $s->vlan, $s))
            ->concat($vlansSinSubred->map(fn (Vlan $v) => $this->fila($v->dominio, $v, null)));

        return $filas->sortBy(fn ($f) => [$f['dominio']['nombre'], $f['vlan']['numero'] ?? 9999, $f['subred']['red'] ?? ''])->values()->all();
    }

    private function fila($dominio, ?Vlan $vlan, ?Subred $s): array
    {
        $uso = null;
        $puerta = null;
        if ($s) {
            $cidr = Ipv4::cidr($s->red);
            $total = Ipv4::cantidadAsignable($cidr);
            $enDhcp = $s->rangos->sum(fn ($r) => Ipv4::aEntero($r->ip_fin) - Ipv4::aEntero($r->ip_inicio) + 1);
            $uso = [
                'total' => $total,
                'usadas' => $s->usadas_count,
                'dinamicas' => $s->dinamicas_count,
                'en_dhcp' => $enDhcp,
                'libres' => max(0, $total - $enDhcp - $s->usadas_count - ($s->puerta_enlace ? 1 : 0)),
            ];
            $puerta = $s->puerta_enlace ? AsignacionIp::where('dominio_direccionamiento_id', $s->dominio_direccionamiento_id)
                ->where('direccion', $s->puerta_enlace)->with('interfaz.dispositivo')->first() : null;
        }

        return [
            'clave' => $s ? "s{$s->id}" : "v{$vlan->id}",
            'dominio' => ['id' => $dominio->id, 'nombre' => $dominio->nombre],
            'vlan' => $vlan ? ['id' => $vlan->id, 'numero' => $vlan->numero, 'nombre' => $vlan->nombre] : null,
            'subred' => $s ? ['id' => $s->id, 'red' => $s->red, 'descripcion' => $s->descripcion] : null,
            'puerta_enlace' => $s?->puerta_enlace,
            'puerta_dispositivo' => $puerta ? ['id' => $puerta->interfaz->dispositivo->id, 'nombre' => $puerta->interfaz->dispositivo->nombre] : null,
            'rangos_dhcp' => $s ? $s->rangos->map(fn ($r) => "{$r->ip_inicio} – {$r->ip_fin}")->values()->all() : [],
            'uso' => $uso,
            'ambientes' => $this->ambientes($s, $vlan),
        ];
    }

    /** Donde están los equipos con IP de la subred y los cableados a puertos de acceso de la VLAN. */
    private function ambientes(?Subred $s, ?Vlan $vlan): array
    {
        $dispositivos = collect();
        if ($s) {
            $dispositivos = $dispositivos->concat(Interfaz::whereIn('id', AsignacionIp::where('subred_id', $s->id)->select('interfaz_id'))->pluck('dispositivo_id'));
        }
        if ($vlan) {
            foreach (Interfaz::where('vlan_acceso_id', $vlan->id)->get() as $puerto) {
                if ($remoto = $this->enlaces->remoto($puerto)) {
                    $dispositivos->push($remoto->dispositivo_id);
                }
            }
        }
        $ambientes = Ambiente::whereIn('id', Dispositivo::whereIn('id', $dispositivos->unique())->vigentes()->select('ambiente_id'))
            ->with('piso.edificio')->get();

        return $ambientes->sortBy(fn (Ambiente $a) => [$a->piso->edificio->nombre, $a->piso->nivel, $a->nombre])->map(fn (Ambiente $a) => [
            'id' => $a->id,
            'nombre' => $a->nombre,
            'piso_id' => $a->piso_id,
            'edificio_id' => $a->piso->edificio_id,
            'ubicacion' => "{$a->piso->edificio->nombre} / {$a->piso->nombre}",
        ])->values()->all();
    }
}
