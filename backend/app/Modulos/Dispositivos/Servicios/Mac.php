<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;

/** Direcciones MAC: la del equipo y, si se registran, las de sus puertos. */
final class Mac
{
    public const FORMATO = 'regex:/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/';

    /** AA:BB:CC:DD:EE:FF, AA-BB-…, AABB.CCDD.EEFF o sin separadores → «aa:bb:cc:dd:ee:ff»; null si no es una MAC. */
    public static function normalizar(?string $texto): ?string
    {
        $mac = strtolower(preg_replace('/[:.\-\s]/', '', (string) $texto));

        return preg_match('/^[0-9a-f]{12}$/', $mac) ? implode(':', str_split($mac, 2)) : null;
    }

    /** Otro equipo que ya la tiene, como MAC del equipo o de uno de sus puertos. */
    public static function duenio(string $mac, ?int $excepto): ?Dispositivo
    {
        return Dispositivo::query()
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))
            ->where(fn ($q) => $q->where('direccion_mac', $mac)
                ->orWhereIn('id', Interfaz::where('direccion_mac', $mac)->select('dispositivo_id')))
            ->first(['id', 'codigo_interno', 'nombre']);
    }
}
