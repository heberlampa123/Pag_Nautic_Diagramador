<?php

namespace App\Modulos\Consultas\Reportes;

use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Dispositivos\Servicios\ListadoInventario;
use App\Modulos\Organizacion\Modelos\Custodio;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Cuántos equipos hay por lugar, categoría, tipo, marca o custodio, con su estado (RF-28). Mismos filtros y totales que el inventario. */
class ReporteInventario implements Reporte
{
    /** ?agrupar → nombre, id, texto y detalle de cada grupo. */
    private const GRUPOS = [
        'categoria' => ['Categoría', 'ca.id', 'ca.nombre', 'null'],
        'tipo' => ['Tipo', 't.id', 't.nombre', 'ca.nombre'],
        'marca' => ['Marca', 'f.id', 'f.nombre', 'null'],
        'sede' => ['Sede', 's.id', 's.nombre', 'null'],
        'edificio' => ['Edificio', 'e.id', 'e.nombre', 's.nombre'],
        'piso' => ['Piso', 'p.id', 'p.nombre', "e.nombre || ' · ' || s.nombre"],
        'ambiente' => ['Ambiente', 'a.id', 'a.nombre', "p.nombre || ' · ' || e.nombre || ' · ' || s.nombre"],
        'custodio' => ['Custodio', 'cu.id', 'cu.nombre_completo', 'cu.cargo'],
    ];

    public function __construct(private ConsultaInventario $inventario, private ListadoInventario $listado) {}

    public function titulo(): string
    {
        return 'Reporte de inventario';
    }

    public function datos(Request $request): array
    {
        $grupos = $this->grupos($request);
        $estados = [];
        foreach ($grupos as $g) {
            foreach ($g['estados'] as $estado => $n) {
                $estados[$estado] = ($estados[$estado] ?? 0) + $n;
            }
        }

        return ['data' => $grupos->map(fn (array $g) => [...$g, 'estados' => (object) $g['estados']])->all(),
            'resumen' => ['total' => $grupos->sum('total'), 'estados' => (object) $estados]];
    }

    public function filtros(Request $request): array
    {
        return ['Agrupado por' => mb_strtolower(self::GRUPOS[$this->agrupar($request)][0]), ...$this->inventario->textoFiltros($request)];
    }

    public function hojas(Request $request): array
    {
        $grupos = $this->grupos($request);
        [$etiqueta, , , $detalle] = self::GRUPOS[$this->agrupar($request)];
        $conDetalle = $detalle !== 'null';
        $fila = fn (string $nombre, ?string $detalle, int $total, callable $de) => [
            $nombre, ...($conDetalle ? [$detalle] : []), $total, ...array_map($de, array_keys(Dispositivo::ETIQUETAS_ESTADO)),
        ];

        return [
            new Hoja('Resumen', [$etiqueta, ...($conDetalle ? ['Detalle'] : []), 'Total', ...array_values(Dispositivo::ETIQUETAS_ESTADO)], $grupos->count(), fn () => [
                ...$grupos->map(fn (array $g) => $fila($g['nombre'], $g['detalle'], $g['total'], fn ($e) => $g['estados'][$e] ?? 0)),
                $fila('Total', null, $grupos->sum('total'), fn ($e) => $grupos->sum(fn ($g) => $g['estados'][$e] ?? 0)),
            ], ancha: [$etiqueta, 'Detalle']),
            $this->listado->hoja($this->inventario->filtrar($request), $request->user()),
        ];
    }

    private function agrupar(Request $request): string
    {
        $permitidos = array_keys(self::GRUPOS);
        if (! $request->user()->can('viewAny', Custodio::class)) {
            $permitidos = array_diff($permitidos, ['custodio']);
        }

        return $request->validate(['agrupar' => ['nullable', Rule::in($permitidos)]])['agrupar'] ?? 'categoria';
    }

    /** @return Collection<int, array{id: ?int, nombre: string, detalle: ?string, icono: ?string, total: int, estados: array<string, int>}> */
    private function grupos(Request $request): Collection
    {
        $por = $this->agrupar($request);
        [, $id, $nombre, $detalle] = self::GRUPOS[$por];
        $icono = $por === 'tipo' ? 't.icono' : 'null';

        return DB::table('dispositivos as d')
            ->whereIn('d.id', $this->inventario->filtrar($request)->select('id'))
            ->join('modelos_dispositivo as m', 'm.id', '=', 'd.modelo_dispositivo_id')
            ->join('tipos_dispositivo as t', 't.id', '=', 'm.tipo_dispositivo_id')
            ->join('categorias_dispositivo as ca', 'ca.id', '=', 't.categoria_dispositivo_id')
            ->join('fabricantes as f', 'f.id', '=', 'd.fabricante_id')
            ->leftJoin('ambientes as a', 'a.id', '=', 'd.ambiente_id')
            ->leftJoin('pisos as p', 'p.id', '=', 'a.piso_id')
            ->leftJoin('edificios as e', 'e.id', '=', 'p.edificio_id')
            ->leftJoin('sedes as s', 's.id', '=', 'e.sede_id')
            ->leftJoin('custodios as cu', 'cu.id', '=', 'd.custodio_id')
            ->selectRaw("{$id} as id, {$nombre} as nombre, {$detalle} as detalle, {$icono} as icono, d.estado, count(*) as total")
            ->groupByRaw('1, 2, 3, 4, 5')
            ->get()
            ->groupBy('id')
            ->map(fn (Collection $filas) => [
                'id' => $filas[0]->id,
                'nombre' => $filas[0]->nombre ?? ($por === 'custodio' ? 'Sin custodio' : 'Por ubicar'),
                'detalle' => $filas[0]->detalle,
                'icono' => $filas[0]->icono,
                'total' => $filas->sum('total'),
                'estados' => $filas->pluck('total', 'estado')->all(),
            ])
            ->values()->sortBy([['total', 'desc'], ['nombre', 'asc']])->values();
    }
}
