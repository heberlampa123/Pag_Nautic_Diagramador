<?php

namespace App\Modulos\Consultas\Reportes;

use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Dispositivos\Servicios\DescripcionEvento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Puertos ocupados, libres e inhabilitados de los equipos que reparten la red (RF-29). Un puerto con cable cuenta como ocupado. */
class ReportePuertos implements Reporte
{
    use ConPaginas;

    private const TIPOS = ['switch', 'patch_panel', 'odf', 'router'];

    public function __construct(private ConsultaInventario $inventario) {}

    public function titulo(): string
    {
        return 'Reporte de puertos';
    }

    public function datos(Request $request): array
    {
        $consulta = $this->consulta($request);
        $suma = (clone $consulta)->toBase()->selectRaw('sum(u.total) as total, sum(u.ocupados) as ocupados, sum(u.inhabilitados) as inhabilitados')->first();

        return $this->pagina(
            $this->conDatos($consulta)->paginate(15),
            fn (Dispositivo $d) => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'tipo' => ['nombre' => $d->modelo->tipo->nombre, 'icono' => $d->modelo->tipo->icono],
                'lugar' => DescripcionEvento::lugar($d->ambiente),
                ...$this->cuentas($d),
            ],
            $this->cuentas($suma),
        );
    }

    public function filtros(Request $request): array
    {
        return $this->inventario->textoFiltros($request);
    }

    public function hojas(Request $request): array
    {
        $consulta = $this->consulta($request);

        return [new Hoja('Puertos', ['Equipo', 'Tipo', 'Ubicación', 'Puertos', 'Ocupados', 'Libres', 'Inhabilitados', 'Ocupación %'],
            (clone $consulta)->count(), fn () => $this->conDatos($consulta)->lazy(500)->map(function (Dispositivo $d) {
                $n = $this->cuentas($d);

                return [
                    $d->nombre, $d->modelo->tipo->nombre, DescripcionEvento::lugar($d->ambiente) ?? 'Por ubicar',
                    $n['total'], $n['ocupados'], $n['libres'], $n['inhabilitados'], (int) round($n['ocupados'] * 100 / $n['total']),
                ];
            }), ancha: ['Equipo', 'Ubicación'])];
    }

    /** @return array{total: int, ocupados: int, libres: int, inhabilitados: int} */
    private function cuentas(object $fila): array
    {
        $n = ['total' => (int) $fila->total, 'ocupados' => (int) $fila->ocupados, 'inhabilitados' => (int) $fila->inhabilitados];

        return [...$n, 'libres' => $n['total'] - $n['ocupados'] - $n['inhabilitados']];
    }

    private function consulta(Request $request): Builder
    {
        $cableados = DB::table('extremos_conexion as e')->join('conexiones as c', 'c.id', '=', 'e.conexion_id')
            ->whereNull('c.fin_en')->distinct()->select('e.interfaz_id');
        $uso = DB::table('interfaces as i')->leftJoinSub($cableados, 'x', 'x.interfaz_id', '=', 'i.id')
            ->where('i.clase', 'fisica')->where('i.medio', '!=', 'inalambrico')
            ->selectRaw('i.dispositivo_id, count(*) as total, count(x.interfaz_id) as ocupados, count(*) filter (where x.interfaz_id is null and not i.habilitada) as inhabilitados')
            ->groupBy('i.dispositivo_id');

        return Dispositivo::query()
            ->whereIn('dispositivos.id', $this->inventario->filtrar($request)->vigentes()->select('id'))
            ->whereHas('modelo.tipo', fn ($t) => $t->whereIn('icono', self::TIPOS))
            ->joinSub($uso, 'u', 'u.dispositivo_id', '=', 'dispositivos.id');
    }

    private function conDatos(Builder $consulta): Builder
    {
        return $consulta->select('dispositivos.*', 'u.total', 'u.ocupados', 'u.inhabilitados')
            ->with('modelo.tipo', 'ambiente.piso.edificio')
            // Primero los más llenos: son los que se quedan sin lugar. Entre los vacíos, los ya ubicados.
            ->orderByRaw('u.ocupados::numeric / u.total desc, u.ocupados desc, dispositivos.ambiente_id is null')
            ->orderBy('dispositivos.nombre')->orderBy('dispositivos.id');
    }
}
