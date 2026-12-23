<?php

namespace App\Modulos\TopologiaFisica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mapa del edificio (RF-20): pisos con sus ambientes,
 * un resumen de equipos por ambiente y los enlaces troncales entre ambientes, que se
 * deducen de los cables vigentes (no se dibujan a mano).
 *
 * Entrega solo datos, sin coordenadas de pantalla: la geometría la arma el cliente,
 * para que la misma respuesta sirva a una vista 2D o, más adelante, 3D.
 */
class ServicioMapaEdificio
{
    /** Íconos de tipo que cuentan como núcleo (routers y firewalls). */
    private const NUCLEO = ['router', 'firewall'];

    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    /** Edificios vigentes que el usuario puede ver, para elegir cuál abrir. */
    public function edificios(Usuario $usuario): array
    {
        return $this->acceso->filtrarVisibles(Edificio::query(), $usuario, Edificio::NIVEL)
            ->whereNull('dado_de_baja_en')
            ->with('sede')
            ->withCount(['pisos' => fn ($q) => $q->whereNull('dado_de_baja_en')])
            ->orderBy('nombre')
            ->get()
            ->map(fn (Edificio $e) => ['id' => $e->id, 'nombre' => $e->nombre, 'sede_id' => $e->sede_id, 'sede' => $e->sede->nombre, 'pisos_count' => $e->pisos_count])
            ->sortBy(['sede', 'nombre'])->values()->all();
    }

    public function mapa(Edificio $edificio, Usuario $usuario): array
    {
        $pisos = $edificio->pisos()->whereNull('dado_de_baja_en')->orderBy('nivel')->get();
        $ambientes = Ambiente::whereIn('piso_id', $pisos->pluck('id'))->whereNull('dado_de_baja_en')
            ->with('tipo')->orderByDesc('es_tecnico_principal')->orderBy('nombre')->get();
        $ids = $ambientes->pluck('id');
        $visibles = $this->acceso->veTodo($usuario)
            ? $ids->flip()
            : $this->acceso->filtrarVisibles(Ambiente::whereIn('id', $ids), $usuario, Ambiente::NIVEL)->pluck('id')->flip();

        $resumenes = $this->resumenes($ids);
        $libres = $this->puertosLibres($ids);
        [$troncales, $externos] = $this->enlaces($ids);

        return [
            'edificio' => ['id' => $edificio->id, 'nombre' => $edificio->nombre, 'sede' => ['id' => $edificio->sede_id, 'nombre' => $edificio->sede->nombre]],
            'pisos' => $pisos->map(fn ($p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'nivel' => $p->nivel,
                'ambientes' => $ambientes->where('piso_id', $p->id)->map(fn (Ambiente $a) => [
                    'id' => $a->id,
                    'nombre' => $a->nombre,
                    'codigo' => $a->codigo,
                    'tipo' => $a->tipo->nombre,
                    'es_area_comun' => $a->es_area_comun,
                    'es_principal' => $a->es_tecnico_principal,
                    'visible' => $visibles->has($a->id),
                    // Fuera del ámbito de quien consulta: se ve que existe, no su contenido (RN-27).
                    'resumen' => $visibles->has($a->id)
                        ? ($resumenes[$a->id] ?? $this->vacio()) + ['puertos_libres' => (int) ($libres[$a->id] ?? 0)]
                        : null,
                ])->values()->all(),
            ])->values()->all(),
            'troncales' => $troncales,
            'externos' => $externos,
            'totales' => [
                'pisos' => $pisos->count(),
                'ambientes' => $ambientes->where('es_area_comun', false)->count(),
                'equipos' => collect($resumenes)->only($visibles->keys())->sum('equipos'),
                'troncales' => count($troncales),
                'puertos_libres' => (int) collect($libres)->only($visibles->keys())->sum(),
            ],
            'puede_gestionar' => $this->acceso->puedeGestionar($usuario, Edificio::NIVEL, $edificio->id),
        ];
    }

    /** @return array<int, array<string, int>> por ambiente, sin los dados de baja */
    private function resumenes(Collection $ambientes): array
    {
        $filas = DB::table('dispositivos as d')
            ->join('modelos_dispositivo as m', 'm.id', '=', 'd.modelo_dispositivo_id')
            ->join('tipos_dispositivo as t', 't.id', '=', 'm.tipo_dispositivo_id')
            ->whereIn('d.ambiente_id', $ambientes)
            ->where('d.estado', '!=', Dispositivo::DADO_DE_BAJA)
            ->groupBy('d.ambiente_id', 't.icono', 't.es_pasivo', 't.es_rack', 'd.estado')
            ->selectRaw('d.ambiente_id, t.icono, t.es_pasivo, t.es_rack, d.estado, count(*) as total')
            ->get();

        $resumenes = [];
        foreach ($filas as $f) {
            $r = $resumenes[$f->ambiente_id] ?? $this->vacio();
            $n = (int) $f->total;
            if ($f->es_rack) {
                $r['racks'] += $n;
            } else {
                $r['equipos'] += $n;
                match (true) {
                    in_array($f->icono, self::NUCLEO, true) => $r['routers'] += $n,
                    $f->icono === 'switch' => $r['switches'] += $n,
                    $f->icono === 'access_point' => $r['aps'] += $n,
                    (bool) $f->es_pasivo => $r['pasivos'] += $n,
                    default => $r['finales'] += $n,
                };
            }
            // Equipos con borde de alerta (RN-45).
            if (in_array($f->estado, ['averiado', 'en_mantenimiento'], true)) {
                $r['alertas'] += $n;
            }
            $resumenes[$f->ambiente_id] = $r;
        }

        return $resumenes;
    }

    private function vacio(): array
    {
        return ['equipos' => 0, 'routers' => 0, 'switches' => 0, 'aps' => 0, 'pasivos' => 0, 'finales' => 0, 'racks' => 0, 'alertas' => 0];
    }

    /** Puertos físicos habilitados y sin cable de los switches vigentes, por ambiente. */
    private function puertosLibres(Collection $ambientes): Collection
    {
        return DB::table('interfaces as i')
            ->join('dispositivos as d', 'd.id', '=', 'i.dispositivo_id')
            ->join('modelos_dispositivo as m', 'm.id', '=', 'd.modelo_dispositivo_id')
            ->join('tipos_dispositivo as t', 't.id', '=', 'm.tipo_dispositivo_id')
            ->whereIn('d.ambiente_id', $ambientes)
            ->where('d.estado', '!=', Dispositivo::DADO_DE_BAJA)
            ->where('t.icono', 'switch')
            ->where('i.clase', 'fisica')
            ->where('i.habilitada', true)
            ->whereNotExists(fn ($q) => $q->from('extremos_conexion as e')->whereColumn('e.interfaz_id', 'i.id')->where('e.activo', true))
            ->groupBy('d.ambiente_id')
            ->selectRaw('d.ambiente_id, count(*) as total')
            ->pluck('total', 'ambiente_id');
    }

    /**
     * Cables vigentes cuyos extremos están en ambientes distintos, agrupados por par de ambientes y medio.
     * Dentro del edificio son troncales; hacia otro edificio, enlaces externos.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function enlaces(Collection $ambientes): array
    {
        $filas = DB::table('conexiones as c')
            ->whereNull('c.fin_en')
            ->join('extremos_conexion as ea', fn ($j) => $j->on('ea.conexion_id', '=', 'c.id')->where('ea.extremo', 'a'))
            ->join('extremos_conexion as eb', fn ($j) => $j->on('eb.conexion_id', '=', 'c.id')->where('eb.extremo', 'b'))
            ->join('interfaces as ia', 'ia.id', '=', 'ea.interfaz_id')
            ->join('interfaces as ib', 'ib.id', '=', 'eb.interfaz_id')
            ->join('dispositivos as da', 'da.id', '=', 'ia.dispositivo_id')
            ->join('dispositivos as db', 'db.id', '=', 'ib.dispositivo_id')
            ->join('tipos_cable as tc', 'tc.id', '=', 'c.tipo_cable_id')
            ->whereColumn('da.ambiente_id', '!=', 'db.ambiente_id')
            ->where(fn ($q) => $q->whereIn('da.ambiente_id', $ambientes)->orWhereIn('db.ambiente_id', $ambientes))
            ->selectRaw('least(da.ambiente_id, db.ambiente_id) as a, greatest(da.ambiente_id, db.ambiente_id) as b, tc.medio, count(*) as cables')
            ->groupByRaw('least(da.ambiente_id, db.ambiente_id), greatest(da.ambiente_id, db.ambiente_id), tc.medio')
            ->orderByRaw('1, 2, 3')->get();

        $propios = $ambientes->flip();
        $troncales = [];
        $externos = [];
        $ajenos = Ambiente::with('piso.edificio')
            ->whereIn('id', $filas->flatMap(fn ($f) => [$f->a, $f->b])->reject(fn ($id) => $propios->has($id))->unique())
            ->get()->keyBy('id');
        foreach ($filas as $f) {
            if ($propios->has($f->a) && $propios->has($f->b)) {
                $troncales[] = ['id' => "{$f->a}-{$f->b}-{$f->medio}", 'a' => $f->a, 'b' => $f->b, 'medio' => $f->medio, 'cables' => (int) $f->cables];
            } else {
                [$propio, $ajeno] = $propios->has($f->a) ? [$f->a, $f->b] : [$f->b, $f->a];
                $destino = $ajenos[$ajeno];
                $externos[] = [
                    'ambiente_id' => $propio,
                    'destino' => ['ambiente_id' => $ajeno, 'edificio_id' => $destino->piso->edificio_id, 'nombre' => "{$destino->piso->edificio->nombre} / {$destino->piso->nombre} / {$destino->nombre}"],
                    'medio' => $f->medio,
                    'cables' => (int) $f->cables,
                ];
            }
        }

        return [$troncales, $externos];
    }
}
