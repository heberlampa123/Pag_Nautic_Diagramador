<?php

use App\Modulos\Seguridad\Middleware\ExigirCambioPassword;
use App\Modulos\Seguridad\Middleware\VerificarUsuarioActivo;
use Illuminate\Support\Facades\Route;

/*
| Cada módulo declara sus rutas en app/Modulos/<Modulo>/rutas.php
| (bajo /api, requieren la sesión de Sanctum) y, si las tiene, las
| rutas sin sesión en app/Modulos/<Modulo>/rutas_publicas.php.
*/
foreach (glob(app_path('Modulos/*/rutas_publicas.php')) as $rutas) {
    require $rutas;
}

Route::middleware(['auth:sanctum', VerificarUsuarioActivo::class, ExigirCambioPassword::class])->group(function () {
    foreach (glob(app_path('Modulos/*/rutas.php')) as $rutas) {
        require $rutas;
    }
});
