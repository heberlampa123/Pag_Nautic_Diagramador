<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaLogica\Modelos\Vlan;
use App\Modulos\TopologiaLogica\Recursos\InterfazRedRecurso;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * VLAN que lleva cada cable, según el modo de los puertos en que termina su enlace. Los pasivos (patch panel, ODF)
 * dejan pasar la señal por el mismo puerto: todos los cables del camino llevan la misma VLAN.
 */
class ServicioVlanCables
{
    /**
     * @param  iterable<int>  $conexiones
     * @return array<int, array{modo: string, vlans: list<array<string, mixed>>, conflicto: bool}> solo los cables con VLAN
     */
    public function deConexiones(iterable $conexiones): array
    {
        $pedidas = collect($conexiones)->unique()->values();
        $extremos = $this->caminos($pedidas);
        $cadena = $this->cadenas($extremos);

        $puertos = $extremos->filter(fn ($e) => ! $e->tiene_caras && $e->modo_puerto !== null);
        $permitidas = DB::table('interfaz_vlan')->whereIn('interfaz_id', $puertos->pluck('config_id')->unique())->get()
            ->groupBy('interfaz_id')->map(fn (Collection $filas) => $filas->pluck('vlan_id')->all());
        $vlans = Vlan::whereIn('id', $puertos->pluck('vlan_acceso_id')->merge($permitidas->flatten())->filter()->unique())->get()->keyBy('id');

        $porCadena = $puertos->groupBy(fn ($e) => $cadena[$e->conexion_id])
            ->map(fn (Collection $extremosCadena) => $this->resumir(
                $extremosCadena->map(fn ($e) => [
                    'modo' => $e->modo_puerto,
                    'vlans' => $e->modo_puerto === 'acceso' ? [$e->vlan_acceso_id] : ($permitidas[$e->config_id] ?? []),
                ]),
                $vlans,
            ));

        return $pedidas->filter(fn (int $id) => isset($cadena[$id], $porCadena[$cadena[$id]]))
            ->mapWithKeys(fn (int $id) => [$id => $porCadena[$cadena[$id]]])->all();
    }

    /** Extremos de los cables pedidos y de los que siguen el mismo camino a través de los pasivos. */
    private function caminos(Collection $pendientes): Collection
    {
        $extremos = collect();
        $vistos = [];
        while ($pendientes->isNotEmpty()) {
            foreach ($pendientes as $id) {
                $vistos[$id] = true;
            }
            // Un puerto agregado toma la VLAN de su agregación.
            $nuevos = DB::table('extremos_conexion as e')
                ->join('interfaces as i', 'i.id', '=', 'e.interfaz_id')
                ->join('interfaces as c', 'c.id', '=', DB::raw('COALESCE(i.agregacion_id, i.id)'))
                ->where('e.activo', true)->whereIn('e.conexion_id', $pendientes)
                ->get(['e.conexion_id', 'e.interfaz_id', 'i.tiene_caras', 'c.id as config_id', 'c.modo_puerto', 'c.vlan_acceso_id']);
            $extremos = $extremos->concat($nuevos);
            $pendientes = DB::table('extremos_conexion')->where('activo', true)
                ->whereIn('interfaz_id', $nuevos->where('tiene_caras', true)->pluck('interfaz_id')->unique())
                ->pluck('conexion_id')->unique()->reject(fn (int $id) => isset($vistos[$id]))->values();
        }

        return $extremos;
    }

    /** @return array<int, int> conexión → cadena a la que pertenece */
    private function cadenas(Collection $extremos): array
    {
        $padre = $extremos->pluck('conexion_id', 'conexion_id')->all();
        $raiz = function (int $id) use (&$padre): int {
            while ($padre[$id] !== $id) {
                $id = $padre[$id];
            }

            return $id;
        };
        foreach ($extremos->where('tiene_caras', true)->groupBy('interfaz_id') as $mismos) {
            foreach ($mismos as $e) {
                $padre[$raiz($e->conexion_id)] = $raiz($mismos->first()->conexion_id);
            }
        }

        return collect(array_keys($padre))->mapWithKeys(fn (int $id) => [$id => $raiz($id)])->all();
    }

    /**
     * Con un solo extremo configurado vale el suyo. Entre dos troncales pasan las VLAN que ambos permiten.
     * Hay conflicto si los extremos no coinciden: otra VLAN de acceso, acceso contra troncal o troncales sin VLAN en común.
     *
     * @param  Collection<int, array{modo: string, vlans: list<int>}>  $puertos
     */
    private function resumir(Collection $puertos, Collection $vlans): array
    {
        $listas = $puertos->pluck('vlans')->all();
        $comunes = array_values(array_intersect(...$listas));
        $conflicto = $puertos->pluck('modo')->unique()->count() > 1 || $comunes === [];
        $ids = $conflicto ? array_unique(array_merge(...$listas)) : $comunes;

        return [
            'modo' => $puertos->contains('modo', 'troncal') ? 'troncal' : 'acceso',
            'vlans' => $vlans->whereIn('id', $ids)->sortBy('numero')->map(fn (Vlan $v) => InterfazRedRecurso::vlan($v))->values()->all(),
            'conflicto' => $conflicto,
        ];
    }
}
