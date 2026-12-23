<?php

use App\Modulos\Seguridad\Controladores\AutenticacionControlador;
use App\Modulos\Seguridad\Controladores\PermisoExcepcionalControlador;
use App\Modulos\Seguridad\Controladores\RolControlador;
use App\Modulos\Seguridad\Controladores\UsuarioControlador;
use Illuminate\Support\Facades\Route;

Route::controller(AutenticacionControlador::class)->prefix('auth')->name('auth.')->group(function () {
    Route::get('/usuario', 'usuarioActual')->name('usuario');
    Route::post('/cerrar-sesion', 'cerrarSesion')->name('cerrar-sesion');
    Route::put('/password', 'cambiarPassword')->name('cambiar-password');
});

Route::prefix('seguridad')->name('seguridad.')->group(function () {
    Route::apiResource('usuarios', UsuarioControlador::class)->except('destroy');
    Route::controller(UsuarioControlador::class)->prefix('usuarios/{usuario}')->name('usuarios.')->group(function () {
        Route::post('/activar', 'activar')->name('activar');
        Route::post('/desactivar', 'desactivar')->name('desactivar');
        Route::post('/restablecer-password', 'restablecerPassword')->name('restablecer-password');
        Route::post('/asignaciones', 'asignarRol')->name('asignaciones.store');
        Route::delete('/asignaciones/{asignacion}', 'quitarAsignacion')->name('asignaciones.destroy');
    });

    Route::get('/permisos', [RolControlador::class, 'permisos'])->name('permisos');
    Route::get('/ambitos', [RolControlador::class, 'ambitos'])->name('ambitos');
    Route::apiResource('roles', RolControlador::class)->parameters(['roles' => 'rol']);

    Route::apiResource('permisos-excepcionales', PermisoExcepcionalControlador::class)->only(['index', 'store', 'show'])
        ->parameters(['permisos-excepcionales' => 'permisoExcepcional']);
    Route::post('/permisos-excepcionales/{permisoExcepcional}/revocar', [PermisoExcepcionalControlador::class, 'revocar'])
        ->name('permisos-excepcionales.revocar');
});
