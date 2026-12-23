<?php

namespace App\Modulos\Seguridad\Servicios;

use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Inicio y cierre de sesión con bloqueo por intentos fallidos (RF-01, RN-17, RNF-03).
 * Cada intento queda en la auditoría (RNF-04).
 */
class ServicioAutenticacion
{
    public const MAX_INTENTOS = 5;

    public const MINUTOS_BLOQUEO = 15;

    public const MENSAJE_CREDENCIALES = 'Usuario o contraseña incorrectos.';

    public function __construct(private ServicioAuditoria $auditoria) {}

    public function iniciarSesion(string $usuario, string $password): Usuario
    {
        $cuenta = Usuario::where('usuario', $usuario)->first();

        if ($cuenta?->bloqueado_hasta?->isFuture()) {
            $this->auditarFallo($usuario, $cuenta, 'cuenta_bloqueada');
            $this->rechazarPorBloqueo($cuenta);
        }

        if (! $cuenta || ! Hash::check($password, $cuenta->password)) {
            $this->auditarFallo($usuario, $cuenta, 'credenciales_invalidas');
            if ($cuenta) {
                $this->registrarIntentoFallido($cuenta);
            }
            throw ValidationException::withMessages(['usuario' => self::MENSAJE_CREDENCIALES]);
        }

        // Un usuario desactivado recibe el mismo mensaje genérico.
        if (! $cuenta->activo) {
            $this->auditarFallo($usuario, $cuenta, 'usuario_inactivo');
            throw ValidationException::withMessages(['usuario' => self::MENSAJE_CREDENCIALES]);
        }

        $cuenta->forceFill([
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
            'ultimo_acceso' => now(),
        ])->save();

        Auth::guard('web')->login($cuenta);
        request()->session()->regenerate();
        $this->auditoria->registrar('inicio_sesion', $cuenta, usuarioId: $cuenta->id);

        return $cuenta;
    }

    public function cerrarSesion(): void
    {
        $this->auditoria->registrar('cierre_sesion', Auth::guard('web')->user());

        Auth::guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    public function cambiarPassword(Usuario $cuenta, string $nueva): void
    {
        // El trait Auditable lo registra como "actualizado" con la contraseña oculta.
        $cuenta->forceFill([
            'password' => $nueva,
            'debe_cambiar_password' => false,
        ])->save();
    }

    private function registrarIntentoFallido(Usuario $cuenta): void
    {
        $intentos = $cuenta->intentos_fallidos + 1;

        if ($intentos >= self::MAX_INTENTOS) {
            $cuenta->forceFill([
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => now()->addMinutes(self::MINUTOS_BLOQUEO),
            ])->save();

            $this->auditoria->registrar('bloqueo_cuenta', $cuenta, nuevos: [
                'bloqueado_hasta' => $cuenta->bloqueado_hasta->toIso8601String(),
            ], usuarioId: $cuenta->id);

            $this->rechazarPorBloqueo($cuenta);
        }

        $cuenta->forceFill(['intentos_fallidos' => $intentos])->save();
    }

    /** El usuario escrito se guarda para rastrear intentos con nombres inexistentes. */
    private function auditarFallo(string $usuario, ?Usuario $cuenta, string $motivo): void
    {
        $this->auditoria->registrar('inicio_fallido', $cuenta, nuevos: compact('usuario', 'motivo'), usuarioId: $cuenta?->id);
    }

    private function rechazarPorBloqueo(Usuario $cuenta): never
    {
        $minutos = (int) ceil(now()->diffInSeconds($cuenta->bloqueado_hasta) / 60);

        throw ValidationException::withMessages([
            'usuario' => "La cuenta está bloqueada por intentos fallidos. Intente de nuevo en {$minutos} minuto(s).",
        ])->status(423);
    }
}
