<?php

use App\Modulos\Catalogo\Controladores\CategoriaControlador;
use App\Modulos\Catalogo\Controladores\MarcaControlador;
use App\Modulos\Catalogo\Controladores\ModeloControlador;
use App\Modulos\Catalogo\Controladores\NomenclaturaControlador;
use App\Modulos\Catalogo\Controladores\TipoControlador;
use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use Illuminate\Support\Facades\Route;

Route::prefix('catalogo')->name('catalogo.')->group(function () {
    Route::get('/categorias', [CategoriaControlador::class, 'index'])->name('categorias.index');
    Route::post('/categorias', [CategoriaControlador::class, 'store'])->name('categorias.store');
    Route::put('/categorias/{categoria}', [CategoriaControlador::class, 'update'])->name('categorias.update');
    Route::delete('/categorias/{categoria}', [CategoriaControlador::class, 'destroy'])->name('categorias.destroy');

    Route::get('/tipos', [TipoControlador::class, 'index'])->name('tipos.index');
    Route::post('/tipos', [TipoControlador::class, 'store'])->name('tipos.store');
    Route::get('/tipos/{tipo}', [TipoControlador::class, 'show'])->name('tipos.show');
    Route::put('/tipos/{tipo}', [TipoControlador::class, 'update'])->name('tipos.update');
    Route::delete('/tipos/{tipo}', [TipoControlador::class, 'destroy'])->name('tipos.destroy');

    Route::get('/marcas', [MarcaControlador::class, 'index'])->name('marcas.index');
    Route::post('/marcas', [MarcaControlador::class, 'store'])->name('marcas.store');
    Route::put('/marcas/{marca}', [MarcaControlador::class, 'update'])->name('marcas.update');
    Route::delete('/marcas/{marca}', [MarcaControlador::class, 'destroy'])->name('marcas.destroy');

    Route::get('/modelos', [ModeloControlador::class, 'index'])->name('modelos.index');
    Route::post('/modelos', [ModeloControlador::class, 'store'])->name('modelos.store');
    Route::get('/modelos/{modelo}', [ModeloControlador::class, 'show'])->name('modelos.show');
    Route::put('/modelos/{modelo}', [ModeloControlador::class, 'update'])->name('modelos.update');
    Route::delete('/modelos/{modelo}', [ModeloControlador::class, 'destroy'])->name('modelos.destroy');
    Route::post('/modelos/{modelo}/aprobar', [ModeloControlador::class, 'aprobar'])->name('modelos.aprobar');
    Route::post('/modelos/{modelo}/fusionar', [ModeloControlador::class, 'fusionar'])->name('modelos.fusionar');

    Route::get('/nomenclatura', [NomenclaturaControlador::class, 'index'])->name('nomenclatura.index');
    Route::get('/nomenclatura/propuesta', [NomenclaturaControlador::class, 'propuesta'])->name('nomenclatura.propuesta');
    Route::put('/nomenclatura/{objetivo}', [NomenclaturaControlador::class, 'update'])
        ->whereIn('objetivo', array_keys(ConvencionNombre::PREDETERMINADOS))
        ->name('nomenclatura.update');
});
