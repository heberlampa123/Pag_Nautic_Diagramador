<?php

namespace App\Modulos\TopologiaFisica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;

/**
 * Recorrido de un enlace (RF-21): desde un cable, sigue por los elementos pasivos uniendo
 * la cara frontal y la posterior del mismo puerto, hasta llegar a equipos activos.
 * PC – roseta – patch panel – switch son 4 elementos y 3 cables.
 */
class ServicioRecorrido
{
    /** Tope de saltos por lado, por si los datos tuvieran un ciclo. */
    private const MAXIMO = 50;

    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    public function recorrido(Conexion $inicial, Usuario $usuario): array
    {
        $inicial->loadMissing('extremos.interfaz', 'tipoCable', 'categoriaCable');
        [$a, $b] = $inicial->extremos->all();
        $vistas = [$inicial->id => true];

        // Hacia cada lado: [conexión, extremo cercano, extremo lejano] en orden de alejamiento.
        $haciaA = $this->extender($a, $vistas);
        $haciaB = $this->extender($b, $vistas);

        /** @var list<array{0: Conexion, 1: ExtremoConexion, 2: ExtremoConexion}> $tramos del extremo A al B */
        $tramos = [
            ...array_reverse(array_map(fn ($t) => [$t[0], $t[2], $t[1]], $haciaA)),
            [$inicial, $a, $b],
            ...$haciaB,
        ];

        // Cada elemento: el puerto por el que entra y el puerto por el que sale.
        $elementos = [];
        foreach ($tramos as $i => [$conexion, $desde, $hasta]) {
            if ($i === 0) {
                $elementos[] = ['extremo_entrada' => null, 'extremo_salida' => $desde];
            } else {
                $elementos[array_key_last($elementos)]['extremo_salida'] = $desde;
            }
            $elementos[] = ['extremo_entrada' => $hasta, 'extremo_salida' => null];
        }

        $ids = collect($elementos)->map(fn ($e) => ($e['extremo_entrada'] ?? $e['extremo_salida'])->interfaz->dispositivo_id);
        $dispositivos = Dispositivo::whereIn('id', $ids)->with('modelo.tipo', 'ambiente.piso.edificio')->get()->keyBy('id');
        $cables = collect($tramos)->map(fn ($t) => $t[0]);
        $primero = $dispositivos[$ids->first()];
        $ultimo = $dispositivos[$ids->last()];

        return [
            'conexion_id' => $inicial->id,
            'elementos' => collect($elementos)->map(fn ($e, $i) => $this->elemento($dispositivos[$ids[$i]], $e, $usuario))->values()->all(),
            'cables' => $cables->map(fn (Conexion $c) => [
                'id' => $c->id,
                'tipo' => $c->tipoCable->nombre,
                'medio' => $c->tipoCable->medio,
                'categoria' => $c->categoriaCable?->nombre,
                'tramo' => $c->tramo,
                'etiqueta' => $c->etiqueta,
                'longitud_m' => $c->longitud_m === null ? null : (float) $c->longitud_m,
            ])->values()->all(),
            'longitud_total_m' => $cables->contains(fn (Conexion $c) => $c->longitud_m === null)
                ? null
                : round($cables->sum(fn (Conexion $c) => (float) $c->longitud_m), 2),
            // Termina en un pasivo: falta cablear un tramo (por ejemplo, la roseta sin PC).
            'completo' => ! $primero->modelo->tipo->es_pasivo && ! $ultimo->modelo->tipo->es_pasivo,
        ];
    }

    /**
     * Desde el extremo lejano de un cable: si es un pasivo con caras, sigue por la otra cara del mismo puerto.
     *
     * @param  array<int, true>  $vistas
     * @return list<array{0: Conexion, 1: ExtremoConexion, 2: ExtremoConexion}>
     */
    private function extender(ExtremoConexion $extremo, array &$vistas): array
    {
        $tramos = [];
        for ($i = 0; $i < self::MAXIMO; $i++) {
            $interfaz = $extremo->interfaz;
            if (! $interfaz->tiene_caras) {
                break;
            }
            $otraCara = $extremo->cara === 'frontal' ? 'posterior' : 'frontal';
            $cercano = ExtremoConexion::where('interfaz_id', $interfaz->id)->where('cara', $otraCara)->where('activo', true)
                ->with('conexion.extremos.interfaz', 'conexion.tipoCable', 'conexion.categoriaCable')
                ->first();
            if (! $cercano || isset($vistas[$cercano->conexion_id])) {
                break;
            }
            $vistas[$cercano->conexion_id] = true;
            $lejano = $cercano->conexion->extremos->first(fn (ExtremoConexion $e) => $e->id !== $cercano->id);
            $cercano->setRelation('interfaz', $interfaz);
            $tramos[] = [$cercano->conexion, $cercano, $lejano];
            $extremo = $lejano;
        }

        return $tramos;
    }

    private function elemento(Dispositivo $d, array $e, Usuario $usuario): array
    {
        // Fuera del ámbito de quien consulta: se ve que existe, no sus datos (RN-27).
        $visible = $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $d->ambiente_id);
        $puerto = fn (?ExtremoConexion $x) => $x ? ['puerto' => $x->interfaz->nombre, 'cara' => $x->cara] : null;

        return [
            'dispositivo' => [
                'id' => $d->id,
                'nombre' => $visible ? $d->nombre : 'Equipo de otro ámbito',
                'estado' => $d->estado,
                'tipo' => ['nombre' => $d->modelo->tipo->nombre, 'icono' => $d->modelo->tipo->icono, 'es_pasivo' => $d->modelo->tipo->es_pasivo],
                'ambiente_id' => $d->ambiente_id,
                'ubicacion' => $visible ? "{$d->ambiente->piso->edificio->nombre} / {$d->ambiente->piso->nombre} / {$d->ambiente->nombre}" : null,
                'visible' => $visible,
            ],
            'entrada' => $puerto($e['extremo_entrada']),
            'salida' => $puerto($e['extremo_salida']),
        ];
    }
}
