<?php

namespace Tests;

use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use Database\Seeders\PuntosRedSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Rol con menos permisos, como el que puede crear el administrador: opera equipos, pero no cablea ni configura la red. */
    protected const OPERADOR = 'Operador (prueba)';

    /** Los puntos de red no vienen en esta versión, pero lo programado para ellos se sigue probando. */
    protected function crearTipoRoseta(): void
    {
        $this->seed(PuntosRedSeeder::class);
    }

    protected function rolId(string $nombre): int
    {
        if ($nombre === self::OPERADOR && ! Rol::where('nombre', $nombre)->exists()) {
            Rol::create(['nombre' => $nombre, 'descripcion' => 'Prueba', 'es_sistema' => false])->permisos()
                ->sync(Permiso::whereIn('codigo', ['dispositivos.operar', 'consultas.ver', 'consultas.institucion'])->pluck('id'));
        }

        return Rol::where('nombre', $nombre)->firstOrFail()->id;
    }
}
