<?php

use App\Modulos\TopologiaFisica\Controladores\ConexionControlador;
use App\Modulos\TopologiaFisica\Controladores\DiagramaFisicoControlador;
use App\Modulos\TopologiaFisica\Controladores\MapaEdificioControlador;
use App\Modulos\TopologiaFisica\Controladores\TipoCableControlador;
use Illuminate\Support\Facades\Route;

Route::prefix('catalogo')->name('catalogo.')->group(function () {
    Route::get('/tipos-cable', [TipoCableControlador::class, 'index'])->name('tipos-cable.index');
    Route::post('/tipos-cable', [TipoCableControlador::class, 'store'])->name('tipos-cable.store');
    Route::put('/tipos-cable/{tipoCable}', [TipoCableControlador::class, 'update'])->name('tipos-cable.update');
    Route::delete('/tipos-cable/{tipoCable}', [TipoCableControlador::class, 'destroy'])->name('tipos-cable.destroy');
});

// Mapa del edificio: pisos, ambientes y enlaces troncales (RF-20).
Route::get('/topologia/edificios', [MapaEdificioControlador::class, 'index'])->name('topologia.edificios');
Route::get('/topologia/edificios/{edificio}/mapa', [MapaEdificioControlador::class, 'show'])->name('topologia.mapa');
Route::get('/topologia/edificios/{edificio}/cableado-vertical', [MapaEdificioControlador::class, 'cableadoVertical'])->name('topologia.cableado-vertical');
// Conectar con otro piso: a qué equipos del edificio puede llegar un cable.
Route::get('/topologia/edificios/{edificio}/destinos-cable', [MapaEdificioControlador::class, 'destinosCable'])->name('topologia.destinos-cable');

// Topología física de un piso (RF-20).
Route::get('/topologia/pisos/{piso}/fisico', [DiagramaFisicoControlador::class, 'piso'])->name('topologia.fisico.piso');
// Forma de los cables (puntos de quiebre), una por piso.
Route::put('/topologia/pisos/{piso}/trazos', [DiagramaFisicoControlador::class, 'trazoPiso'])->name('topologia.trazos.piso');

// Conexiones físicas (RF-18, RF-19, RF-38).
Route::get('/dispositivos/{dispositivo}/conexiones', [ConexionControlador::class, 'index'])->name('dispositivos.conexiones');
Route::get('/dispositivos/{dispositivo}/puertos-disponibles', [ConexionControlador::class, 'puertos'])->name('dispositivos.puertos-disponibles');
Route::prefix('conexiones')->name('conexiones.')->group(function () {
    Route::post('/', [ConexionControlador::class, 'store'])->name('store');
    Route::put('/color', [ConexionControlador::class, 'color'])->name('color');
    Route::get('/{conexion}', [ConexionControlador::class, 'show'])->name('show');
    Route::put('/{conexion}', [ConexionControlador::class, 'update'])->name('update');
    Route::post('/{conexion}/desconectar', [ConexionControlador::class, 'desconectar'])->name('desconectar');
    Route::post('/{conexion}/reemplazar', [ConexionControlador::class, 'reemplazar'])->name('reemplazar');
    Route::get('/{conexion}/recorrido', [ConexionControlador::class, 'recorrido'])->name('recorrido');
    Route::get('/{conexion}/etiqueta-propuesta', [ConexionControlador::class, 'etiqueta'])->name('etiqueta');
});
