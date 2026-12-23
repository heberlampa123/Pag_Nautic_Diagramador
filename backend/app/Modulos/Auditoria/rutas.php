<?php

use App\Modulos\Auditoria\Controladores\AuditoriaControlador;
use Illuminate\Support\Facades\Route;

// Rutas del módulo Auditoria (prefijo /api, middleware auth:sanctum). Solo lectura: los registros no cambian.
Route::prefix('auditoria')->name('auditoria.')->group(function () {
    Route::get('/', [AuditoriaControlador::class, 'index'])->name('index');
    Route::get('/opciones', [AuditoriaControlador::class, 'opciones'])->name('opciones');
    Route::get('/exportar', [AuditoriaControlador::class, 'exportar'])->name('exportar');
    Route::get('/{registro}', [AuditoriaControlador::class, 'show'])->whereNumber('registro')->name('show');
});
