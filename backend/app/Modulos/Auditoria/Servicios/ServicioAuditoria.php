<?php

namespace App\Modulos\Auditoria\Servicios;

use App\Modulos\Auditoria\Modelos\Auditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Registra eventos en la auditoría con usuario, IP y navegador (RNF-04).
 */
class ServicioAuditoria
{
    private static bool $enPausa = false;

    /** Solo para los datos de la instalación: ningún usuario los hizo y taparían los primeros cambios reales. */
    public static function sinRegistrar(callable $accion): void
    {
        self::$enPausa = true;
        try {
            $accion();
        } finally {
            self::$enPausa = false;
        }
    }

    public static function enPausa(): bool
    {
        return self::$enPausa;
    }

    /**
     * @param  string  $evento  creado, actualizado, eliminado, inicio_sesion, inicio_fallido, ...
     * @param  int|null  $usuarioId  quién lo hizo; por defecto el usuario con sesión
     */
    public function registrar(
        string $evento,
        ?Model $auditable = null,
        ?array $anteriores = null,
        ?array $nuevos = null,
        ?int $usuarioId = null,
    ): Auditoria {
        $solicitud = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return Auditoria::create([
            'usuario_id' => $usuarioId ?? Auth::guard('web')->id(),
            'evento' => $evento,
            'auditable_tipo' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'valores_anteriores' => $anteriores,
            'valores_nuevos' => $nuevos,
            'direccion_ip' => $solicitud?->ip(),
            'agente_usuario' => $solicitud?->userAgent(),
        ]);
    }
}
