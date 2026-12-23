<?php

namespace App\Modulos\TopologiaFisica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Support\Facades\DB;

/**
 * Cableado vertical del edificio (backbone): los racks de cada piso con sus equipos montados y los cables
 * vigentes entre equipos de racks distintos, agrupados por par de racks y tipo de cable. Lo que va a racks
 * de otro edificio sale como enlace externo. Sin coordenadas: el cliente arma el dibujo.
 */
class ServicioCableadoVertical
{
    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    public function cableado(Edificio $edificio, Usuario $usuario): array
    {
        $pisos = $edificio->pisos()->whereNull('dado_de_baja_en')->orderBy('nivel')->get();
        $ambientes = Ambiente::whereIn('piso_id', $pisos->pluck('id'))->whereNull('dado_de_baja_en')->get()->keyBy('id');
        $racks = Dispositivo::vigentes()->whereIn('ambiente_id', $ambientes->keys())
            ->whereHas('modelo.tipo', fn ($q) => $q->where('es_rack', true))
            ->with(['montados' => fn ($q) => $q->vigentes()->with('modelo.tipo')->orderBy('posicion_rack_u')])
            ->orderBy('nombre')->get();
        $visible = fn (int $ambienteId) => $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $ambienteId);

        $filas = DB::table('conexiones as c')
            ->whereNull('c.fin_en')
            ->join('extremos_conexion as ea', fn ($j) => $j->on('ea.conexion_id', '=', 'c.id')->where('ea.extremo', 'a'))
            ->join('extremos_conexion as eb', fn ($j) => $j->on('eb.conexion_id', '=', 'c.id')->where('eb.extremo', 'b'))
            ->join('interfaces as ia', 'ia.id', '=', 'ea.interfaz_id')
            ->join('interfaces as ib', 'ib.id', '=', 'eb.interfaz_id')
            ->join('dispositivos as da', 'da.id', '=', 'ia.dispositivo_id')
            ->join('dispositivos as db', 'db.id', '=', 'ib.dispositivo_id')
            ->join('tipos_cable as tc', 'tc.id', '=', 'c.tipo_cable_id')
            ->whereNotNull('da.rack_id')->whereNotNull('db.rack_id')
            ->whereColumn('da.rack_id', '!=', 'db.rack_id')
            ->where('da.estado', '!=', Dispositivo::DADO_DE_BAJA)->where('db.estado', '!=', Dispositivo::DADO_DE_BAJA)
            ->where(fn ($q) => $q->whereIn('da.rack_id', $racks->pluck('id'))->orWhereIn('db.rack_id', $racks->pluck('id')))
            ->select('da.rack_id as rack_a', 'db.rack_id as rack_b', 'da.id as id_a', 'db.id as id_b', 'da.nombre as equipo_a', 'db.nombre as equipo_b', 'ia.nombre as puerto_a', 'ib.nombre as puerto_b', 'tc.nombre as tipo', 'tc.medio')
            ->orderBy('c.id')->get();

        $propios = $racks->keyBy('id');
        $ajenos = Dispositivo::with('ambiente.piso.edificio')
            ->whereIn('id', $filas->flatMap(fn ($f) => [$f->rack_a, $f->rack_b])->reject(fn ($id) => $propios->has($id))->unique())
            ->get()->keyBy('id');

        $enlaces = [];
        $externos = [];
        foreach ($filas as $f) {
            if ($propios->has($f->rack_a) && $propios->has($f->rack_b)) {
                [$a, $b, $ea, $eb, $ia, $ib] = $f->rack_a < $f->rack_b
                    ? [$f->rack_a, $f->rack_b, "{$f->equipo_a} {$f->puerto_a}", "{$f->equipo_b} {$f->puerto_b}", $f->id_a, $f->id_b]
                    : [$f->rack_b, $f->rack_a, "{$f->equipo_b} {$f->puerto_b}", "{$f->equipo_a} {$f->puerto_a}", $f->id_b, $f->id_a];
                $clave = "{$a}-{$b}-{$f->tipo}";
                $enlaces[$clave] ??= ['id' => $clave, 'a' => $a, 'b' => $b, 'tipo' => $f->tipo, 'medio' => $f->medio, 'cables' => 0, 'detalle' => []];
                $enlaces[$clave]['cables']++;
                // Equipos de cada extremo: el dibujo une el cable a su fila dentro del rack.
                $enlaces[$clave]['detalle'][] = ['a' => $ea, 'b' => $eb, 'equipo_a' => $ia, 'equipo_b' => $ib];
            } else {
                [$rack, $ajeno] = $propios->has($f->rack_a) ? [$f->rack_a, $f->rack_b] : [$f->rack_b, $f->rack_a];
                $destino = $ajenos[$ajeno];
                $clave = "{$rack}-{$ajeno}-{$f->tipo}";
                $externos[$clave] ??= [
                    'rack' => $rack,
                    'destino' => [
                        'edificio_id' => $destino->ambiente->piso->edificio_id,
                        'nombre' => "{$destino->ambiente->piso->edificio->nombre} / {$destino->ambiente->piso->nombre} / {$destino->nombre}",
                    ],
                    'tipo' => $f->tipo,
                    'medio' => $f->medio,
                    'cables' => 0,
                ];
                $externos[$clave]['cables']++;
            }
        }

        return [
            'edificio' => ['id' => $edificio->id, 'nombre' => $edificio->nombre],
            'pisos' => $pisos->map(fn ($p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'nivel' => $p->nivel,
                'racks' => $racks->filter(fn (Dispositivo $r) => $ambientes[$r->ambiente_id]->piso_id === $p->id)
                    ->map(function (Dispositivo $r) use ($ambientes, $visible) {
                        $ve = $visible($r->ambiente_id);
                        $ambiente = $ambientes[$r->ambiente_id];

                        return [
                            'id' => $r->id,
                            'nombre' => $r->nombre,
                            'capacidad_u' => $r->capacidad_rack_u,
                            'ambiente' => ['id' => $ambiente->id, 'nombre' => $ambiente->nombre, 'es_principal' => $ambiente->es_tecnico_principal],
                            'visible' => $ve,
                            'equipos' => $ve ? $r->montados->map(fn (Dispositivo $m) => [
                                'id' => $m->id,
                                'nombre' => $m->nombre,
                                'tipo' => $m->modelo->tipo->nombre,
                                'icono' => $m->modelo->tipo->icono,
                                'es_pasivo' => $m->modelo->tipo->es_pasivo,
                                'posicion' => $m->posicion_rack_u,
                                'unidades' => $m->unidades_rack,
                            ])->values()->all() : [],
                        ];
                    })->values()->all(),
            ])->values()->all(),
            'enlaces' => array_values($enlaces),
            'externos' => array_values($externos),
        ];
    }

    /**
     * A dónde puede llegar un cable dentro del edificio: por piso, los equipos con puertos libres de su medio,
     * agrupados por rack (o por ambiente si están sueltos). Solo donde el usuario puede conectar (RN-18).
     */
    public function destinos(Edificio $edificio, TipoCable $cable, Usuario $usuario): array
    {
        $pisos = $edificio->pisos()->whereNull('dado_de_baja_en')->orderBy('nivel')->get();
        $ambientes = Ambiente::whereIn('piso_id', $pisos->pluck('id'))->whereNull('dado_de_baja_en')->get()
            ->filter(fn (Ambiente $a) => $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $a->id)
                && $usuario->tienePermisoEn('conexiones.gestionar', Ambiente::NIVEL, $a->id))
            ->keyBy('id');

        // Un puerto de pasivo tiene dos caras: sirve mientras le quede una libre.
        $libres = DB::table('interfaces as i')
            ->join('dispositivos as d', 'd.id', '=', 'i.dispositivo_id')
            ->whereIn('d.ambiente_id', $ambientes->keys())
            ->where('i.clase', 'fisica')->where('i.habilitada', true)->where('i.medio', $cable->medio)
            ->whereRaw('(select count(*) from extremos_conexion e where e.interfaz_id = i.id and e.activo) < (case when i.tiene_caras then 2 else 1 end)')
            ->groupBy('i.dispositivo_id')
            ->selectRaw('i.dispositivo_id, count(*) as total')
            ->pluck('total', 'dispositivo_id');

        $equipos = Dispositivo::vigentes()->whereIn('id', $libres->keys())->with('modelo.tipo', 'rack')
            ->orderByDesc('posicion_rack_u')->orderBy('nombre')->get()
            ->groupBy(fn (Dispositivo $d) => $ambientes[$d->ambiente_id]->piso_id);

        return $pisos->map(function ($p) use ($equipos, $ambientes, $libres) {
            $grupos = ($equipos[$p->id] ?? collect())
                ->groupBy(fn (Dispositivo $d) => $d->rack_id ? "r{$d->rack_id}" : "a{$d->ambiente_id}")
                ->map(function ($grupo, string $clave) use ($ambientes, $libres) {
                    $ambiente = $ambientes[$grupo[0]->ambiente_id];
                    $nombre = $ambiente->es_area_comun ? 'Áreas comunes' : $ambiente->nombre;

                    return [
                        'id' => $clave,
                        'rack' => $grupo[0]->rack?->nombre,
                        'ambiente' => $nombre,
                        'equipos' => $grupo->map(fn (Dispositivo $d) => [
                            'id' => $d->id,
                            'nombre' => $d->nombre,
                            'codigo_interno' => $d->codigo_interno,
                            'icono' => $d->modelo->tipo->icono,
                            'estado' => $d->estado,
                            'puertos_libres' => (int) $libres[$d->id],
                        ])->values()->all(),
                    ];
                })
                // Primero los racks: ahí termina casi siempre el cableado entre pisos.
                ->sortBy(fn ($g) => ($g['rack'] ? '0' : '1').$g['ambiente'].$g['rack'])->values();

            return [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'nivel' => $p->nivel,
                'puertos_libres' => $grupos->sum(fn ($g) => array_sum(array_column($g['equipos'], 'puertos_libres'))),
                'grupos' => $grupos->all(),
            ];
        })->values()->all();
    }
}
