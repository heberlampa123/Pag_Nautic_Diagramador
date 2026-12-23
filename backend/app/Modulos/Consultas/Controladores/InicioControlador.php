<?php

namespace App\Modulos\Consultas\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Modelos\EventoDispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Panel de inicio (RF-43): lo que el usuario puede ver, resumido en una sola consulta.
 * Los equipos dados de baja no cuentan.
 */
class InicioControlador extends Controller
{
    private const MOVIMIENTOS = 5;

    private const TIPOS = 6;

    public function __construct(private ServicioAccesoInfraestructura $acceso, private ConsultaInventario $inventario) {}

    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Dispositivo::class);
        // Los mismos equipos que muestra el inventario, sin los dados de baja.
        $equipos = $this->inventario->visibles($request->user())->vigentes();

        return response()->json(['data' => [
            'equipos' => [
                'total' => (clone $equipos)->count(),
                'por_ubicar' => (clone $equipos)->whereNull('ambiente_id')->count(),
                'sin_codigo' => (clone $equipos)->whereNull('codigo_patrimonial')
                    ->whereHas('modelo.tipo', fn ($t) => $t->where('es_pasivo', false))->count(),
                'estados' => (object) (clone $equipos)->toBase()->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado')->all(),
            ],
            'puertos' => $this->puertos($equipos),
            'edificios' => $this->edificios($request, $equipos),
            'tipos' => $this->tipos($equipos),
            'atencion' => (clone $equipos)->whereIn('estado', ['averiado', 'en_mantenimiento'])
                ->with('modelo.tipo', 'ambiente.piso.edificio')
                ->orderBy('estado')->orderBy('nombre')->limit(5)->get()
                ->map(fn (Dispositivo $d) => [
                    'id' => $d->id, 'nombre' => $d->nombre, 'icono' => $d->modelo->tipo->icono,
                    'estado' => $d->estado, 'lugar' => $this->lugar($d->ambiente),
                ]),
            'movimientos' => $this->movimientos($equipos),
        ]]);
    }

    /** Puertos físicos con cable: total y ocupados por una conexión vigente. */
    private function puertos(Builder $equipos): array
    {
        $puertos = DB::table('interfaces')->where('clase', 'fisica')->where('medio', '!=', 'inalambrico')
            ->whereIn('dispositivo_id', (clone $equipos)->select('id'));

        return [
            'total' => (clone $puertos)->count(),
            'ocupados' => $puertos->whereExists(fn ($q) => $q->from('extremos_conexion')
                ->join('conexiones', 'conexiones.id', '=', 'extremos_conexion.conexion_id')
                ->whereColumn('extremos_conexion.interfaz_id', 'interfaces.id')
                ->whereNull('conexiones.fin_en'))->count(),
        ];
    }

    /** Cada edificio con los equipos de cada piso según su estado. */
    private function edificios(Request $request, Builder $equipos): Collection
    {
        $conteos = (clone $equipos)->toBase()
            ->join('ambientes', 'ambientes.id', '=', 'dispositivos.ambiente_id')
            ->selectRaw('ambientes.piso_id, dispositivos.estado, count(*) as total')
            ->groupBy('ambientes.piso_id', 'dispositivos.estado')
            ->get()->groupBy('piso_id');

        return $this->acceso->filtrarVisibles(Edificio::query(), $request->user(), Edificio::NIVEL)
            ->whereNull('dado_de_baja_en')
            ->with(['sede', 'pisos' => fn ($q) => $q->whereNull('dado_de_baja_en')->orderBy('nivel')])
            ->orderBy('nombre')
            ->get()
            ->map(fn (Edificio $e) => [
                'id' => $e->id,
                'nombre' => $e->nombre,
                'sede' => $e->sede->nombre,
                'pisos' => $e->pisos->map(fn ($p) => [
                    'nivel' => $p->nivel,
                    'nombre' => $p->nombre,
                    'estados' => (object) ($conteos->get($p->id)?->pluck('total', 'estado')->all() ?? []),
                ]),
            ]);
    }

    private function tipos(Builder $equipos): Collection
    {
        return (clone $equipos)->toBase()
            ->join('modelos_dispositivo as m', 'm.id', '=', 'dispositivos.modelo_dispositivo_id')
            ->join('tipos_dispositivo as t', 't.id', '=', 'm.tipo_dispositivo_id')
            ->selectRaw('t.id, t.nombre, t.icono, count(*) as total')
            ->groupBy('t.id', 't.nombre', 't.icono')
            ->orderByDesc('total')->orderBy('t.nombre')
            ->limit(self::TIPOS)->get();
    }

    /** Lo último que pasó, sin repetir: un cable deja un evento en cada extremo, y ubicar un equipo cambia también su estado. */
    private function movimientos(Builder $equipos): Collection
    {
        $eventos = EventoDispositivo::query()
            ->whereIn('dispositivo_id', (clone $equipos)->select('id'))
            ->with('dispositivo.modelo.tipo', 'autor', 'ambienteDestino.piso.edificio')
            ->orderByDesc('ocurrido_en')->orderByDesc('id')
            ->limit(self::MOVIMIENTOS * 4)->get();
        $momento = fn (EventoDispositivo $e) => $e->dispositivo_id.'@'.$e->ocurrido_en;
        $ubicados = $eventos->where('tipo_evento', 'cambio_ubicacion')->map($momento)->flip();

        return $eventos
            ->reject(fn (EventoDispositivo $e) => $e->tipo_evento === 'cambio_estado' && $ubicados->has($momento($e)))
            ->unique(function (EventoDispositivo $e) {
                $otro = $e->datos['otro_dispositivo'] ?? null;

                return $otro === null ? $e->id : $e->tipo_evento.$e->ocurrido_en.collect([$e->dispositivo->nombre, $otro])->sort()->implode('|');
            })
            ->take(self::MOVIMIENTOS)->values()
            ->map(fn (EventoDispositivo $e) => [
                'id' => $e->id,
                'tipo_evento' => $e->tipo_evento,
                'ocurrido_en' => $e->ocurrido_en->toIso8601String(),
                'autor' => $e->autor?->nombre,
                'dispositivo' => ['id' => $e->dispositivo_id, 'nombre' => $e->dispositivo->nombre, 'icono' => $e->dispositivo->modelo->tipo->icono],
                'otro' => $e->datos['otro_dispositivo'] ?? null,
                'destino' => $this->lugar($e->ambienteDestino),
                'estado_nuevo' => $e->estado_nuevo,
            ]);
    }

    private function lugar(?Ambiente $a): ?string
    {
        return $a ? "{$a->nombre} · {$a->piso->edificio->nombre}" : null;
    }
}
