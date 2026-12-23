<?php

namespace Database\Seeders;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Database\Seeder;

/** El dominio de direccionamiento de la institución, por defecto (RF-51). */
class DominiosSeeder extends Seeder
{
    public function run(): void
    {
        if (! DominioDireccionamiento::exists()) {
            DominioDireccionamiento::create(['nombre' => 'Institucional', 'por_defecto' => true]);
        }
    }
}
