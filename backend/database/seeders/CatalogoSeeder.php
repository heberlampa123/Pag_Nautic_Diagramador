<?php

namespace Database\Seeders;

use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Servicios\ServicioCatalogo;
use Illuminate\Database\Seeder;

/**
 * Inventario tecnológico inicial del análisis (6.2): 4 categorías y sus tipos.
 * Los puntos de red (rosetas) quedan para la próxima versión: los activa PuntosRedSeeder.
 * Solo si el catálogo está vacío: no se pisan los cambios del administrador.
 */
class CatalogoSeeder extends Seeder
{
    /** Especificaciones de los equipos (D5.5): etiqueta => tipo de dato */
    private const ESPECIFICACIONES = [
        'Procesador' => 'texto',
        'Memoria RAM (GB)' => 'entero',
        'Almacenamiento (GB)' => 'entero',
        'Sistema operativo' => 'texto',
    ];

    /** categoría => [tipo => [ícono, prefijo, pasivo, rack, atributos]] */
    public const CATALOGO = [
        'Equipos informáticos' => [
            'PC de escritorio' => ['pc', 'PC', false, false, self::ESPECIFICACIONES],
            'Laptop' => ['laptop', 'LAP', false, false, self::ESPECIFICACIONES],
            'Estación de trabajo' => ['estacion_trabajo', 'WS', false, false, self::ESPECIFICACIONES],
            'Impresora' => ['impresora', 'IMP', false, false, []],
        ],
        'Redes y comunicaciones' => [
            'Router' => ['router', 'RT', false, false, []],
            'Switch' => ['switch', 'SW', false, false, []],
            'Access point' => ['access_point', 'AP', false, false, []],
            'Firewall' => ['firewall', 'FW', false, false, []],
        ],
        'Servidores y almacenamiento' => [
            'Servidor' => ['servidor', 'SRV', false, false, self::ESPECIFICACIONES],
            'NAS' => ['nas', 'NAS', false, false, []],
            'Unidad de almacenamiento' => ['almacenamiento', 'ALM', false, false, []],
        ],
        'Infraestructura física' => [
            'Rack' => ['rack', 'RK', false, true, []],
            'Gabinete' => ['gabinete', 'GB', false, true, []],
            'Patch panel' => ['patch_panel', 'PP', true, false, []],
            'Distribuidor de fibra (ODF)' => ['odf', 'ODF', true, false, []],
        ],
    ];

    public function run(ServicioCatalogo $servicio): void
    {
        if (CategoriaDispositivo::exists()) {
            return;
        }

        foreach (self::CATALOGO as $nombreCategoria => $tipos) {
            $categoria = CategoriaDispositivo::create(['nombre' => $nombreCategoria]);
            foreach ($tipos as $nombre => [$icono, $prefijo, $pasivo, $rack, $atributos]) {
                $servicio->crearTipo([
                    'categoria_dispositivo_id' => $categoria->id,
                    'nombre' => $nombre,
                    'icono' => $icono,
                    'es_pasivo' => $pasivo,
                    'es_rack' => $rack,
                    'prefijo_nombre' => $prefijo,
                    'atributos' => collect($atributos)->map(fn (string $tipoDato, string $etiqueta) => [
                        'etiqueta' => $etiqueta, 'tipo_dato' => $tipoDato, 'obligatorio' => false,
                    ])->values()->all(),
                ]);
            }
        }
    }
}
