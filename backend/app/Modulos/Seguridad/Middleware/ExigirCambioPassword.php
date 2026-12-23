<?php

namespace App\Modulos\Seguridad\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mientras el usuario deba cambiar su contraseña (RN-20) solo puede
 * consultar su sesión, cambiar la contraseña o cerrar la sesión.
 */
class ExigirCambioPassword
{
    private const PERMITIDAS = ['auth.usuario', 'auth.cambiar-password', 'auth.cerrar-sesion'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->debe_cambiar_password && ! $request->routeIs(...self::PERMITIDAS)) {
            return response()->json(['message' => 'Debe cambiar su contraseña antes de continuar.'], 403);
        }

        return $next($request);
    }
}
