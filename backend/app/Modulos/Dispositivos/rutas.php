<?php

use App\Modulos\Dispositivos\Controladores\DispositivoControlador;
use App\Modulos\Dispositivos\Controladores\MantenimientoControlador;
use Illuminate\Support\Facades\Route;

Route::prefix('dispositivos')->name('dispositivos.')->group(function () {
    Route::get('/', [DispositivoControlador::class, 'index'])->name('index');
    Route::post('/', [DispositivoControlador::class, 'store'])->name('store');
    Route::get('/exportar', [DispositivoControlador::class, 'exportar'])->name('exportar');
    Route::get('/{dispositivo}', [DispositivoControlador::class, 'show'])->name('show');
    Route::put('/{dispositivo}', [DispositivoControlador::class, 'update'])->name('update');
    Route::get('/{dispositivo}/eventos', [DispositivoControlador::class, 'eventos'])->name('eventos');
    Route::put('/{dispositivo}/ubicar', [DispositivoControlador::class, 'ubicar'])->name('ubicar');
    Route::put('/{dispositivo}/almacen', [DispositivoControlador::class, 'devolverAlmacen'])->name('almacen');
    Route::put('/{dispositivo}/ubicacion', [DispositivoControlador::class, 'cambiarUbicacion'])->name('ubicacion');
    Route::put('/{dispositivo}/estado', [DispositivoControlador::class, 'cambiarEstado'])->name('estado');
    Route::put('/{dispositivo}/custodio', [DispositivoControlador::class, 'cambiarCustodio'])->name('custodio');
    Route::put('/{dispositivo}/montaje', [DispositivoControlador::class, 'montar'])->name('montaje');
    Route::get('/{dispositivo}/mantenimientos', [MantenimientoControlador::class, 'index'])->name('mantenimientos.index');
    Route::post('/{dispositivo}/mantenimientos', [MantenimientoControlador::class, 'store'])->name('mantenimientos.store');
    Route::put('/{dispositivo}/mantenimientos/{mantenimiento}', [MantenimientoControlador::class, 'update'])
        ->whereNumber('mantenimiento')->name('mantenimientos.update');
    Route::post('/{dispositivo}/mantenimientos/{mantenimiento}/adjuntos', [MantenimientoControlador::class, 'adjuntar'])
        ->whereNumber('mantenimiento')->name('mantenimientos.adjuntos.store');
    Route::get('/{dispositivo}/adjuntos', [MantenimientoControlador::class, 'adjuntos'])->name('adjuntos.index');
    Route::post('/{dispositivo}/adjuntos', [MantenimientoControlador::class, 'adjuntar'])->name('adjuntos.store');
    Route::put('/{dispositivo}/interfaces/{interfaz}', [DispositivoControlador::class, 'actualizarInterfaz'])
        ->whereNumber('interfaz')
        ->name('interfaces.update');
});

Route::get('/adjuntos/{adjunto}', [MantenimientoControlador::class, 'descargar'])->name('adjuntos.descargar');
Route::delete('/adjuntos/{adjunto}', [MantenimientoControlador::class, 'eliminarAdjunto'])->name('adjuntos.destroy');
