<?php

namespace App\Modulos\Seguridad\Servicios;

use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Roles y sus permisos (RF-33). Los 4 predefinidos no se renombran ni se eliminan,
 * y el Administrador del sistema conserva siempre todos los permisos.
 */
class ServicioRoles
{
    public function __construct(private ServicioAuditoria $auditoria) {}

    /** @param  list<string>  $permisos  códigos */
    public function crear(array $datos, array $permisos): Rol
    {
        return DB::transaction(function () use ($datos, $permisos) {
            $rol = Rol::create([...$datos, 'es_sistema' => false]);
            $this->sincronizarPermisos($rol, $permisos);

            return $rol;
        });
    }

    public function actualizar(Rol $rol, array $datos, array $permisos): Rol
    {
        if ($rol->es_sistema && isset($datos['nombre']) && $datos['nombre'] !== $rol->nombre) {
            $this->rechazar('nombre', 'Los roles predefinidos no pueden renombrarse.');
        }
        if ($rol->nombre === ServicioUsuarios::ROL_ADMINISTRADOR && count($permisos) !== Permiso::count()) {
            $this->rechazar('permisos', 'El Administrador del sistema debe conservar todos los permisos.');
        }

        return DB::transaction(function () use ($rol, $datos, $permisos) {
            $rol->update($datos);
            $this->sincronizarPermisos($rol, $permisos);

            return $rol;
        });
    }

    public function eliminar(Rol $rol): void
    {
        if ($rol->es_sistema) {
            $this->rechazar('rol', 'Los roles predefinidos no pueden eliminarse.');
        }
        if ($rol->asignaciones()->exists()) {
            $this->rechazar('rol', 'El rol está asignado a usuarios; quite las asignaciones primero.');
        }
        DB::transaction(function () use ($rol) {
            $this->sincronizarPermisos($rol, []);
            $rol->delete();
        });
    }

    /** El trait Auditable no ve la tabla rol_permiso: el cambio se audita aquí. */
    private function sincronizarPermisos(Rol $rol, array $codigos): void
    {
        $antes = $rol->permisos()->orderBy('codigo')->pluck('codigo')->all();
        $rol->permisos()->sync(Permiso::whereIn('codigo', $codigos)->pluck('id'));
        $despues = $rol->permisos()->orderBy('codigo')->pluck('codigo')->all();

        if ($antes !== $despues) {
            $this->auditoria->registrar('permisos_actualizados', $rol, ['permisos' => $antes], ['permisos' => $despues]);
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
