<?php

use App\Modulos\Organizacion\Controladores\CustodioControlador;
use App\Modulos\Organizacion\Controladores\UnidadControlador;
use Illuminate\Support\Facades\Route;

Route::prefix('organizacion')->name('organizacion.')->group(function () {
    Route::get('/unidades', [UnidadControlador::class, 'index'])->name('unidades.index');
    Route::post('/unidades', [UnidadControlador::class, 'store'])->name('unidades.store');
    Route::put('/unidades/{unidad}', [UnidadControlador::class, 'update'])->name('unidades.update');
    Route::get('/unidades/{unidad}/ambientes', [UnidadControlador::class, 'ambientes'])->name('unidades.ambientes');
    Route::post('/unidades/{unidad}/desactivar', [UnidadControlador::class, 'desactivar'])->name('unidades.desactivar');
    Route::post('/unidades/{unidad}/activar', [UnidadControlador::class, 'activar'])->name('unidades.activar');

    Route::get('/custodios', [CustodioControlador::class, 'index'])->name('custodios.index');
    Route::post('/custodios', [CustodioControlador::class, 'store'])->name('custodios.store');
    Route::get('/custodios/{custodio}', [CustodioControlador::class, 'show'])->name('custodios.show');
    Route::put('/custodios/{custodio}', [CustodioControlador::class, 'update'])->name('custodios.update');
    Route::post('/custodios/{custodio}/desactivar', [CustodioControlador::class, 'desactivar'])->name('custodios.desactivar');
    Route::post('/custodios/{custodio}/activar', [CustodioControlador::class, 'activar'])->name('custodios.activar');
});
