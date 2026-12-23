<?php

use App\Modulos\Consultas\Controladores\BusquedaControlador;
use App\Modulos\Consultas\Controladores\InicioControlador;
use App\Modulos\Consultas\Controladores\ReporteControlador;
use Illuminate\Support\Facades\Route;

Route::get('/busqueda', BusquedaControlador::class)->name('busqueda');
Route::get('/inicio', InicioControlador::class)->name('inicio');

Route::prefix('reportes/{reporte}')->name('reportes.')->whereIn('reporte', array_keys(ReporteControlador::REPORTES))->group(function () {
    Route::get('/', [ReporteControlador::class, 'ver'])->name('ver');
    Route::get('/exportar', [ReporteControlador::class, 'exportar'])->name('exportar');
});
