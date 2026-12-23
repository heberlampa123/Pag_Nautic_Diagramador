<?php

namespace Database\Seeders;

use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use Illuminate\Database\Seeder;

/**
 * Catálogo de permisos y roles predefinidos (análisis, 8.2 y 8.3).
 * El ámbito de cada rol se define en la asignación al usuario.
 */
class PermisosSeeder extends Seeder
{
    /** codigo => [nombre, modulo] */
    public const PERMISOS = [
        'seguridad.gestionar' => ['Gestionar usuarios, roles, asignaciones y permisos excepcionales', 'Seguridad'],
        'catalogo.gestionar' => ['Gestionar catálogos', 'Catalogo'],
        'modelos.crear' => ['Crear modelos nuevos desde el registro', 'Catalogo'],
        'modelos.validar' => ['Validar, corregir o fusionar modelos por revisar', 'Catalogo'],
        'organizacion.gestionar' => ['Gestionar unidades organizacionales y custodios', 'Organizacion'],
        'infraestructura.gestionar' => ['Registrar sedes, edificios, pisos, ambientes y racks', 'Infraestructura'],
        'planos.gestionar' => ['Crear y modificar planos', 'Infraestructura'],
        'dispositivos.gestionar' => ['Registrar y editar dispositivos', 'Dispositivos'],
        'dispositivos.reemplazar' => ['Reemplazar un dispositivo', 'Dispositivos'],
        'dispositivos.operar' => ['Cambiar ubicación, estado o custodio; registrar mantenimiento', 'Dispositivos'],
        'importacion.ejecutar' => ['Importar desde Excel o CSV', 'Importacion'],
        'conexiones.gestionar' => ['Registrar, desconectar o reemplazar conexiones', 'TopologiaFisica'],
        'direccionamiento.gestionar' => ['Gestionar VLAN, subredes, interfaces y direcciones IP', 'TopologiaLogica'],
        'consultas.ver' => ['Consultar, buscar, ver planos, topologías y reportes', 'Consultas'],
        'consultas.institucion' => ['Consultar toda la institución, sin importar el ámbito', 'Consultas'],
        'auditoria.ver' => ['Consultar el registro de auditoría', 'Auditoria'],
    ];

    /** nombre => [descripcion, permisos] */
    public const ROLES = [
        'Administrador del sistema' => ['Gestiona usuarios, catálogos, unidades, custodios y toda la información.', '*'],
        // Solo el administrador registra, importa y reemplaza equipos; los encargados ubican y mueven los ya registrados.
        'Encargado de red' => ['Ubica y mueve dispositivos, registra mantenimientos, cablea, configura la red y gestiona los planos en su ámbito.', [
            'infraestructura.gestionar', 'planos.gestionar', 'dispositivos.operar', 'conexiones.gestionar',
            'direccionamiento.gestionar', 'consultas.ver', 'consultas.institucion',
        ]],
        'Consulta' => ['Ve inventario, planos, topologías, reportes y auditoría de su ámbito.', [
            'consultas.ver', 'auditoria.ver',
        ]],
        'Pasante' => ['Solo ve inventario, planos, topologías y reportes de su ámbito; no modifica nada ni ve la auditoría.', [
            'consultas.ver',
        ]],
    ];

    public function run(): void
    {
        foreach (self::PERMISOS as $codigo => [$nombre, $modulo]) {
            Permiso::updateOrCreate(['codigo' => $codigo], compact('nombre', 'modulo'));
        }

        foreach (self::ROLES as $nombre => [$descripcion, $codigos]) {
            $rol = Rol::firstOrCreate(['nombre' => $nombre], ['descripcion' => $descripcion, 'es_sistema' => true]);
            // Solo al crearlo: no se pisan los cambios que el administrador hizo después (RF-33).
            if ($rol->wasRecentlyCreated) {
                $permisos = $codigos === '*' ? Permiso::query() : Permiso::whereIn('codigo', $codigos);
                $rol->permisos()->sync($permisos->pluck('id'));
            }
        }
    }
}
