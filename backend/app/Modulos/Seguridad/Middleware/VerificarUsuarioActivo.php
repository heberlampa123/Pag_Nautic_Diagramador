<?php

namespace App\Modulos\Seguridad\Middleware;

use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de un usuario desactivado en su siguiente petición (RF-01).
 */
class VerificarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && ! $usuario->activo) {
            app(ServicioAuditoria::class)->registrar('cierre_sesion', $usuario, nuevos: ['motivo' => 'usuario_desactivado']);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => 'Su cuenta fue desactivada.'], 401);
        }

        return $next($request);
    }
}
