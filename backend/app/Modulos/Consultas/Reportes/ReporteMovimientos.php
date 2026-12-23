<?php

namespace App\Modulos\Consultas\Reportes;

use App\Compartido\Fechas;
use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Dispositivos\Modelos\EventoDispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Dispositivos\Servicios\DescripcionEvento;
use App\Modulos\Organizacion\Modelos\Custodio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Altas, traslados, cambios de estado y custodio, mantenimientos y cableado de un periodo (RF-41). */
class ReporteMovimientos implements Reporte
{
    use ConPaginas;

    private const JUNTO_A_LA_UBICACION = ['cambio_estado', 'cambio_custodio'];

    public function __construct(private ConsultaInventario $inventario) {}

    public function titulo(): string
    {
        return 'Reporte de movimientos';
    }

    public function datos(Request $request): array
    {
        $f = $this->validar($request);
        $ve = $request->user()->can('viewAny', Custodio::class);

        $pagina = $this->deTipo($this->consulta($request, $f), $f)->with('dispositivo.modelo.tipo', ...DescripcionEvento::RELACIONES)->paginate(15);
        $descripciones = $this->descripciones($pagina->getCollection(), $ve);

        return $this->pagina(
            $pagina,
            fn (EventoDispositivo $e) => [
                'id' => $e->id,
                'tipo_evento' => $e->tipo_evento,
                'tipo' => DescripcionEvento::TIPOS[$e->tipo_evento] ?? $e->tipo_evento,
                'ocurrido_en' => $e->ocurrido_en->toIso8601String(),
                'descripcion' => $descripciones[$e->id],
                'motivo' => $e->motivo,
                'realizado_por' => $e->autor?->nombre,
                'dispositivo' => ['id' => $e->dispositivo_id, 'nombre' => $e->dispositivo->nombre, 'icono' => $e->dispositivo->modelo->tipo->icono],
            ],
            // Cuántos hay de cada tipo, sin importar el tipo elegido: sirven para elegir otro.
            [
                'total' => $this->deTipo($this->consulta($request, $f), [])->count(),
                'tipos' => (object) $this->consulta($request, $f)->reorder()->toBase()->selectRaw('tipo_evento, count(*) as total')->groupBy('tipo_evento')->pluck('total', 'tipo_evento')->all(),
            ],
        );
    }

    public function filtros(Request $request): array
    {
        $f = $this->validar($request);

        return Fechas::textoFiltros($f)
            + array_filter(['Movimiento' => DescripcionEvento::TIPOS[$f['tipo_evento'] ?? ''] ?? null])
            + $this->inventario->textoFiltros($request);
    }

    public function hojas(Request $request): array
    {
        $f = $this->validar($request);
        $ve = $request->user()->can('viewAny', Custodio::class);

        return [new Hoja('Movimientos', ['Fecha', 'Equipo', 'Movimiento', 'Detalle', 'Motivo', 'Realizado por'],
            $this->deTipo($this->consulta($request, $f), $f)->count(),
            function () use ($request, $f, $ve) {
                foreach ($this->deTipo($this->consulta($request, $f), $f)->with('dispositivo', ...DescripcionEvento::RELACIONES)->lazy(500)->chunk(500) as $eventos) {
                    $eventos = $eventos->collect();
                    $descripciones = $this->descripciones($eventos, $ve);
                    foreach ($eventos as $e) {
                        yield [
                            Fechas::texto($e->ocurrido_en), $e->dispositivo->nombre, DescripcionEvento::TIPOS[$e->tipo_evento] ?? $e->tipo_evento,
                            $descripciones[$e->id], $e->motivo, $e->autor->nombre ?? 'Sistema',
                        ];
                    }
                }
            }, ancha: ['Equipo', 'Detalle', 'Motivo'])];
    }

    private function validar(Request $request): array
    {
        return $request->validate([...Fechas::REGLAS, 'tipo_evento' => ['nullable', Rule::in(array_keys(DescripcionEvento::TIPOS))]], Fechas::MENSAJES);
    }

    /** Sin elegir un tipo, ubicar un equipo es una sola fila aunque también cambie su estado o su custodio. */
    private function deTipo(Builder $consulta, array $f): Builder
    {
        return $consulta->when($f['tipo_evento'] ?? null, fn ($q, $tipo) => $q->where('tipo_evento', $tipo),
            fn ($q) => $q->whereNot(fn ($q) => $q->whereIn('tipo_evento', self::JUNTO_A_LA_UBICACION)->whereExists(fn ($o) => $o->from('eventos_dispositivo as ubicacion')
                ->where('ubicacion.tipo_evento', 'cambio_ubicacion')
                ->whereColumn('ubicacion.dispositivo_id', 'eventos_dispositivo.dispositivo_id')
                ->whereColumn('ubicacion.ocurrido_en', 'eventos_dispositivo.ocurrido_en')
                ->whereRaw('ubicacion.motivo is not distinct from eventos_dispositivo.motivo'))));
    }

    /**
     * Lo que dice cada movimiento; el de ubicación incluye los cambios de estado y custodio hechos con él.
     *
     * @param  Collection<int, EventoDispositivo>  $eventos
     * @return array<int, string>
     */
    private function descripciones(Collection $eventos, bool $veCustodios): array
    {
        $momento = fn (EventoDispositivo $e) => "{$e->dispositivo_id}@{$e->ocurrido_en}@{$e->motivo}";
        $ubicaciones = $eventos->where('tipo_evento', 'cambio_ubicacion');
        $junto = $ubicaciones->isEmpty() ? collect() : EventoDispositivo::with(DescripcionEvento::RELACIONES)
            ->whereIn('tipo_evento', self::JUNTO_A_LA_UBICACION)
            ->whereIn('dispositivo_id', $ubicaciones->pluck('dispositivo_id')->unique())
            ->whereIn('ocurrido_en', $ubicaciones->pluck('ocurrido_en')->unique())
            ->orderBy('id')->get()->groupBy($momento);

        return $eventos->mapWithKeys(fn (EventoDispositivo $e) => [$e->id => collect([$e])
            ->concat($e->tipo_evento === 'cambio_ubicacion' ? $junto->get($momento($e), []) : [])
            ->map(fn (EventoDispositivo $x) => DescripcionEvento::texto($x, $veCustodios))->implode(' ')])->all();
    }

    private function consulta(Request $request, array $f): Builder
    {
        $equipos = $this->inventario->filtrar($request)->select('id');

        return Fechas::entre(EventoDispositivo::query(), 'ocurrido_en', $f['desde'] ?? null, $f['hasta'] ?? null)
            ->whereIn('dispositivo_id', $equipos)
            // Un cable deja un evento en cada extremo: si se ven los dos, cuenta una vez.
            ->whereNot(fn ($q) => $q->whereIn('tipo_evento', ['conexion', 'desconexion'])->whereExists(fn ($o) => $o->from('eventos_dispositivo as otro')
                ->whereColumn('otro.tipo_evento', 'eventos_dispositivo.tipo_evento')
                ->whereColumn('otro.ocurrido_en', 'eventos_dispositivo.ocurrido_en')
                ->whereRaw("otro.datos->>'conexion_id' = eventos_dispositivo.datos->>'conexion_id'")
                ->whereColumn('otro.id', '<', 'eventos_dispositivo.id')
                ->whereIn('otro.dispositivo_id', clone $equipos)))
            ->orderByDesc('ocurrido_en')->orderByDesc('id');
    }
}
