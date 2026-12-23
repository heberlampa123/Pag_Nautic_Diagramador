<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Modelos\EventoDispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;

/** Un movimiento en una frase: la misma en el historial del equipo, en los reportes y en sus exportaciones. */
class DescripcionEvento
{
    public const TIPOS = [
        'alta' => 'Alta', 'cambio_ubicacion' => 'Ubicación', 'cambio_estado' => 'Estado', 'cambio_custodio' => 'Custodio',
        'mantenimiento' => 'Mantenimiento', 'reemplazo' => 'Reemplazo', 'conexion' => 'Conexión', 'desconexion' => 'Desconexión',
        'fusion_modelo' => 'Modelo',
    ];

    public const RELACIONES = ['autor', 'ambienteOrigen.piso.edificio', 'ambienteDestino.piso.edificio', 'custodioAnterior', 'custodioNuevo'];

    /** Sin permiso para ver custodios, el cambio se nombra sin las personas. */
    public static function texto(EventoDispositivo $e, bool $veCustodios): string
    {
        $datos = $e->datos ?? [];
        $origen = self::lugar($e->ambienteOrigen);
        $destino = self::lugar($e->ambienteDestino);
        $en = isset($datos['rack_nuevo']) ? ' ('.self::rack($datos['rack_nuevo']).')' : '';

        return match ($e->tipo_evento) {
            'alta' => ($destino ? "Alta en {$destino}" : 'Alta por ubicar').' como «'.self::estado($e->estado_nuevo).'»'
                .(isset($datos['rack']) ? ', montado en '.self::rack($datos['rack']) : '').'.',
            'cambio_ubicacion' => match (true) {
                $origen === $destino => 'Montaje: de '.self::rack($datos['rack_anterior'] ?? null).' a '.self::rack($datos['rack_nuevo'] ?? null).'.',
                $origen === null => "Ubicado en {$destino}{$en}.",
                $destino === null => "Devuelto al almacén desde {$origen}.",
                default => "Traslado de {$origen} a {$destino}{$en}.",
            },
            'cambio_estado' => 'Estado: de «'.self::estado($e->estado_anterior).'» a «'.self::estado($e->estado_nuevo).'».',
            'cambio_custodio' => $veCustodios
                ? 'Custodio: de '.($e->custodioAnterior->nombre_completo ?? 'nadie').' a '.($e->custodioNuevo->nombre_completo ?? 'nadie').'.'
                : 'Cambio de custodio.',
            'fusion_modelo' => 'Modelo corregido: de '.($datos['modelo_anterior']['nombre'] ?? '—').' a '.($datos['modelo_nuevo']['nombre'] ?? '—').'.',
            'conexion' => 'Conectado '.self::cable($datos).(isset($datos['cable']) ? " ({$datos['cable']})" : '').'.',
            'desconexion' => 'Desconectado '.self::cable($datos).'.',
            'mantenimiento' => 'Mantenimiento '.($datos['tipo'] ?? '').(empty($datos['resultado']) ? '' : ": {$datos['resultado']}").'.',
            default => (self::TIPOS[$e->tipo_evento] ?? $e->tipo_evento).'.',
        };
    }

    public static function lugar(?Ambiente $ambiente): ?string
    {
        return $ambiente ? "{$ambiente->piso->edificio->nombre} / {$ambiente->piso->nombre} / {$ambiente->nombre}" : null;
    }

    private static function estado(?string $estado): string
    {
        return Dispositivo::ETIQUETAS_ESTADO[$estado] ?? '—';
    }

    private static function cable(array $d): string
    {
        return trim(($d['puerto'] ?? '').' ↔ '.($d['otro_dispositivo'] ?? '').' '.($d['otro_puerto'] ?? ''));
    }

    /** @param  array{nombre: string, posicion: int, unidades: int}|null  $r */
    private static function rack(?array $r): string
    {
        return $r ? "{$r['nombre']}, U{$r['posicion']}".($r['unidades'] > 1 ? '–U'.($r['posicion'] + $r['unidades'] - 1) : '') : 'sin montar';
    }
}
