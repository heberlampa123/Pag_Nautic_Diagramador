<?php

use App\Modulos\Seguridad\Controladores\AutenticacionControlador;
use Illuminate\Support\Facades\Route;

// Rutas del módulo Seguridad sin sesión (prefijo /api).
Route::post('/auth/iniciar-sesion', [AutenticacionControlador::class, 'iniciarSesion'])->name('auth.iniciar-sesion');
