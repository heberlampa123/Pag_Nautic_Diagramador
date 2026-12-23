<?php

use App\Modulos\Infraestructura\Controladores\AmbienteControlador;
use App\Modulos\Infraestructura\Controladores\EdificioControlador;
use App\Modulos\Infraestructura\Controladores\PisoControlador;
use App\Modulos\Infraestructura\Controladores\PlanoControlador;
use App\Modulos\Infraestructura\Controladores\SedeControlador;
use App\Modulos\Infraestructura\Controladores\TrasladoPisoControlador;
use Illuminate\Support\Facades\Route;

// Rutas del módulo Infraestructura (prefijo /api, middleware auth:sanctum).
// Sede › Edificio › Piso › Ambiente: se listan y crean dentro del nivel superior.

Route::prefix('infraestructura')->name('infraestructura.')->group(function () {
    Route::get('/tipos-ambiente', [AmbienteControlador::class, 'tipos'])->name('tipos-ambiente');

    // Plano del piso (RF-07, RF-34 a RF-36).
    Route::get('pisos/{piso}/plano', [PlanoControlador::class, 'show'])->name('planos.show');
    Route::put('pisos/{piso}/plano', [PlanoControlador::class, 'update'])->name('planos.update');
    Route::get('pisos/{piso}/plano/fondo', [PlanoControlador::class, 'fondo'])->name('planos.fondo');
    Route::post('pisos/{piso}/plano/fondo', [PlanoControlador::class, 'subirFondo'])->name('planos.fondo.subir');
    Route::delete('pisos/{piso}/plano/fondo', [PlanoControlador::class, 'quitarFondo'])->name('planos.fondo.quitar');
    Route::put('pisos/{piso}/plano/dibujo', [PlanoControlador::class, 'guardarDibujo'])->name('planos.dibujo');
    Route::post('pisos/{piso}/plano/copiar', [PlanoControlador::class, 'copiar'])->name('planos.copiar');

    Route::get('pisos/{piso}/traslado', [TrasladoPisoControlador::class, 'resumen'])->name('pisos.traslado.resumen');
    Route::post('pisos/{piso}/traslado', [TrasladoPisoControlador::class, 'ejecutar'])->name('pisos.traslado');

    foreach ([
        ['sedes', 'sede', SedeControlador::class, null],
        ['edificios', 'edificio', EdificioControlador::class, 'sedes/{sede}'],
        ['pisos', 'piso', PisoControlador::class, 'edificios/{edificio}'],
        ['ambientes', 'ambiente', AmbienteControlador::class, 'pisos/{piso}'],
    ] as [$plural, $parametro, $controlador, $padre]) {
        $lista = $padre ? "{$padre}/{$plural}" : $plural;
        Route::get($lista, [$controlador, 'index'])->name("{$plural}.index");
        Route::post($lista, [$controlador, 'store'])->name("{$plural}.store");
        Route::get("{$plural}/{{$parametro}}", [$controlador, 'show'])->name("{$plural}.show");
        Route::put("{$plural}/{{$parametro}}", [$controlador, 'update'])->name("{$plural}.update");
        Route::post("{$plural}/{{$parametro}}/baja", [$controlador, 'baja'])->name("{$plural}.baja");
        Route::post("{$plural}/{{$parametro}}/reactivar", [$controlador, 'reactivar'])->name("{$plural}.reactivar");
    }
});
