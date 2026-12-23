<?php

namespace Database\Seeders;

use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Servicios\ServicioCatalogo;
use Illuminate\Database\Seeder;

/**
 * Activa los puntos de red (rosetas), que quedan para la próxima versión: no se llama al instalar.
 * Con el tipo creado aparecen solos su ícono, su nomenclatura y su cableado. Se puede repetir.
 *
 * php artisan db:seed --class=PuntosRedSeeder
 */
class PuntosRedSeeder extends Seeder
{
    public function run(ServicioCatalogo $servicio): void
    {
        if (TipoDispositivo::where('icono', 'punto_red')->exists()) {
            return;
        }

        $tipo = $servicio->crearTipo([
            'categoria_dispositivo_id' => CategoriaDispositivo::firstOrCreate(['nombre' => 'Infraestructura física'])->id,
            'nombre' => 'Punto de red (roseta)',
            'icono' => 'punto_red',
            'es_pasivo' => true,
            'es_rack' => false,
            'prefijo_nombre' => 'PR',
            'atributos' => [],
        ]);
        $marca = Fabricante::firstOrCreate(['nombre' => 'Genérico']);
        foreach (['Roseta simple RJ45 Cat6' => 1, 'Roseta doble RJ45 Cat6' => 2] as $nombre => $puertos) {
            $modelo = $marca->modelos()->create(['tipo_dispositivo_id' => $tipo->id, 'nombre' => $nombre]);
            foreach (range(1, $puertos) as $n) {
                $modelo->puertos()->create(['nombre' => (string) $n, 'posicion' => $n, 'medio' => 'cobre', 'tiene_caras' => true]);
            }
        }
    }
}
