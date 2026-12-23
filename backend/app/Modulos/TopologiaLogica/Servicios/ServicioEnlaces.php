<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;

/**
 * Puerto activo al otro lado del cableado de una interfaz, atravesando patch panels y rosetas
 * (la otra cara del mismo puerto pasivo), como el recorrido de enlace (RF-21).
 */
class ServicioEnlaces
{
    private const MAXIMO = 50;

    public function remoto(Interfaz $interfaz): ?Interfaz
    {
        $extremo = ExtremoConexion::where('interfaz_id', $interfaz->id)->where('activo', true)->first();
        for ($i = 0; $extremo && $i < self::MAXIMO; $i++) {
            $lejano = ExtremoConexion::where('conexion_id', $extremo->conexion_id)->whereKeyNot($extremo->id)->where('activo', true)
                ->with('interfaz.dispositivo')->first();
            if (! $lejano) {
                return null;
            }
            if (! $lejano->interfaz->tiene_caras) {
                return $lejano->interfaz;
            }
            $extremo = ExtremoConexion::where('interfaz_id', $lejano->interfaz_id)->where('activo', true)
                ->where('cara', $lejano->cara === 'frontal' ? 'posterior' : 'frontal')->first();
        }

        return null;
    }
}
