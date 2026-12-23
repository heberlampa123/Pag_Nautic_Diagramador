<?php

namespace App\Modulos\Seguridad\Servicios;

use App\Modulos\Seguridad\Modelos\AsignacionRol;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición, activación y roles de los usuarios (RF-02, RF-03).
 * Los usuarios nunca se eliminan (RN-16) y siempre queda un administrador activo (RN-15).
 */
class ServicioUsuarios
{
    public const ROL_ADMINISTRADOR = 'Administrador del sistema';

    /** El usuario empieza con una contraseña temporal que debe cambiar (RN-20). */
    public function crear(array $datos, string $temporal): Usuario
    {
        return Usuario::create([...$datos, 'password' => $temporal, 'activo' => true, 'debe_cambiar_password' => true]);
    }

    public function actualizar(Usuario $usuario, array $datos): Usuario
    {
        $usuario->update($datos);

        return $usuario;
    }

    public function activar(Usuario $usuario): void
    {
        $usuario->update(['activo' => true]);
    }

    /** Sus sesiones abiertas se cierran en la siguiente petición (VerificarUsuarioActivo). */
    public function desactivar(Usuario $usuario, Usuario $actor): void
    {
        if ($usuario->is($actor)) {
            $this->rechazar('activo', 'No puede desactivar su propia cuenta.');
        }

        DB::transaction(function () use ($usuario) {
            $this->bloquearAdministradores();
            if ($this->esAdministrador($usuario) && $this->administradoresActivos() === 1) {
                $this->rechazar('activo', 'No se puede desactivar al último administrador activo.');
            }
            $usuario->update(['activo' => false]);
        });
    }

    /**
     * Vuelve a una contraseña temporal; el usuario la cambia al entrar (RN-20).
     * La propia no: el sistema pediría cambiarla de inmediato, quizá antes de haberla anotado.
     */
    public function restablecerPassword(Usuario $usuario, string $temporal, Usuario $actor): void
    {
        if ($usuario->is($actor)) {
            $this->rechazar('password', 'Para la suya use «Cambiar contraseña», en el menú de su cuenta.');
        }

        $usuario->forceFill([
            'password' => $temporal,
            'debe_cambiar_password' => true,
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
        ])->save();
    }

    public function asignarRol(Usuario $usuario, array $datos): AsignacionRol
    {
        $ambitoId = $datos['ambito_tipo'] === 'institucion' ? null : (int) $datos['ambito_id'];

        $repetida = $usuario->asignacionesRol()
            ->where('rol_id', $datos['rol_id'])
            ->where('ambito_tipo', $datos['ambito_tipo'])
            ->where(fn ($q) => $ambitoId === null ? $q->whereNull('ambito_id') : $q->where('ambito_id', $ambitoId))
            ->exists();
        if ($repetida) {
            $this->rechazar('rol_id', 'El usuario ya tiene ese rol en ese ámbito.');
        }

        return $usuario->asignacionesRol()->create([
            'rol_id' => $datos['rol_id'],
            'ambito_tipo' => $datos['ambito_tipo'],
            'ambito_id' => $ambitoId,
        ]);
    }

    public function quitarAsignacion(AsignacionRol $asignacion): void
    {
        DB::transaction(function () use ($asignacion) {
            $this->bloquearAdministradores();
            $usuario = $asignacion->usuario;
            $esAsignacionAdmin = $asignacion->rol->nombre === self::ROL_ADMINISTRADOR && $asignacion->ambito_tipo === 'institucion';
            $quedaComoAdmin = $usuario->asignacionesRol()->whereKeyNot($asignacion->id)
                ->where('ambito_tipo', 'institucion')
                ->whereHas('rol', fn ($q) => $q->where('nombre', self::ROL_ADMINISTRADOR))
                ->exists();

            if ($esAsignacionAdmin && $usuario->activo && ! $quedaComoAdmin && $this->administradoresActivos() === 1) {
                $this->rechazar('rol_id', 'No se puede quitar el rol al último administrador activo.');
            }
            $asignacion->delete();
        });
    }

    /** Administrador = usuario activo con el rol Administrador del sistema en toda la institución. */
    public function administradoresActivos(): int
    {
        return Usuario::where('activo', true)
            ->whereHas('asignacionesRol', fn ($q) => $q->where('ambito_tipo', 'institucion')
                ->whereHas('rol', fn ($r) => $r->where('nombre', self::ROL_ADMINISTRADOR)))
            ->count();
    }

    public function esAdministrador(Usuario $usuario): bool
    {
        return $usuario->asignacionesRol()->where('ambito_tipo', 'institucion')
            ->whereHas('rol', fn ($q) => $q->where('nombre', self::ROL_ADMINISTRADOR))
            ->exists();
    }

    /** Evita que dos administradores se desactiven a la vez y no quede ninguno. */
    private function bloquearAdministradores(): void
    {
        Rol::where('nombre', self::ROL_ADMINISTRADOR)->lockForUpdate()->first();
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
