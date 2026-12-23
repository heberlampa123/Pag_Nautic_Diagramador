<?php

namespace Database\Seeders;

use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaFisica\Servicios\ServicioTiposCable;
use Illuminate\Database\Seeder;

/**
 * Tipos de cable iniciales del análisis (tabla 17, RF-55).
 * Solo si el catálogo está vacío: no se pisan los cambios del administrador.
 */
class TiposCableSeeder extends Seeder
{
    /** nombre => [medio, categorías] */
    public const TIPOS = [
        'UTP' => ['cobre', ['Cat5e', 'Cat6', 'Cat6A']],
        'STP' => ['cobre', ['Cat6', 'Cat6A', 'Cat7']],
        'Fibra multimodo' => ['fibra', ['OM3', 'OM4']],
        'Fibra monomodo' => ['fibra', ['OS2']],
        'Consola' => ['consola', []],
    ];

    public function run(ServicioTiposCable $servicio): void
    {
        if (TipoCable::exists()) {
            return;
        }
        foreach (self::TIPOS as $nombre => [$medio, $categorias]) {
            $servicio->guardar([
                'nombre' => $nombre,
                'medio' => $medio,
                'categorias' => array_map(fn ($c) => ['nombre' => $c], $categorias),
            ]);
        }
    }
}
