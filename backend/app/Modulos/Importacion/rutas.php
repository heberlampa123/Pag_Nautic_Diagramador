<?php

use App\Modulos\Importacion\Controladores\ImportacionControlador;
use Illuminate\Support\Facades\Route;

Route::prefix('importacion')->name('importacion.')->group(function () {
    Route::get('/plantilla', [ImportacionControlador::class, 'plantilla'])->name('plantilla');
    Route::post('/revisar', [ImportacionControlador::class, 'revisar'])->name('revisar');
    Route::get('/{token}/correcciones', [ImportacionControlador::class, 'correcciones'])->whereUuid('token')->name('correcciones');
    Route::post('/confirmar', [ImportacionControlador::class, 'confirmar'])->name('confirmar');
});
