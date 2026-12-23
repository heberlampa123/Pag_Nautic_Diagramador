<?php

use App\Modulos\TopologiaLogica\Controladores\AlertasControlador;
use App\Modulos\TopologiaLogica\Controladores\DiagramaLogicoControlador;
use App\Modulos\TopologiaLogica\Controladores\DominioControlador;
use App\Modulos\TopologiaLogica\Controladores\EnlaceLogicoControlador;
use App\Modulos\TopologiaLogica\Controladores\IpControlador;
use App\Modulos\TopologiaLogica\Controladores\PingControlador;
use App\Modulos\TopologiaLogica\Controladores\PlanRedesControlador;
use App\Modulos\TopologiaLogica\Controladores\RedDispositivoControlador;
use App\Modulos\TopologiaLogica\Controladores\SubredControlador;
use App\Modulos\TopologiaLogica\Controladores\VlanControlador;
use App\Modulos\TopologiaLogica\Controladores\VlanEquipoControlador;
use App\Modulos\TopologiaLogica\Controladores\WifiControlador;
use Illuminate\Support\Facades\Route;

Route::prefix('direccionamiento')->name('direccionamiento.')->group(function () {
    // Dominios de direccionamiento (RF-51).
    Route::get('/dominios', [DominioControlador::class, 'index'])->name('dominios.index');
    Route::post('/dominios', [DominioControlador::class, 'store'])->name('dominios.store');
    Route::put('/dominios/{dominio}', [DominioControlador::class, 'update'])->name('dominios.update');
    Route::delete('/dominios/{dominio}', [DominioControlador::class, 'destroy'])->name('dominios.destroy');

    // VLAN (RF-22, RN-48).
    Route::get('/vlans', [VlanControlador::class, 'index'])->name('vlans.index');
    Route::post('/vlans', [VlanControlador::class, 'store'])->name('vlans.store');
    Route::put('/vlans/{vlan}', [VlanControlador::class, 'update'])->name('vlans.update');
    Route::delete('/vlans/{vlan}', [VlanControlador::class, 'destroy'])->name('vlans.destroy');
    Route::get('/vlans/{vlan}/equipos', [VlanEquipoControlador::class, 'equipos'])->name('vlans.equipos');

    // Subredes y rangos DHCP (RF-22, RF-52).
    Route::get('/subredes', [SubredControlador::class, 'index'])->name('subredes.index');
    Route::get('/tabla', [SubredControlador::class, 'tabla'])->name('tabla');
    Route::get('/plan', [PlanRedesControlador::class, 'index'])->name('plan.index');
    Route::get('/plan/{subred}', [PlanRedesControlador::class, 'show'])->name('plan.show');
    Route::get('/plan/{subred}/routers', [PlanRedesControlador::class, 'routers'])->name('plan.routers');
    Route::put('/plan/{subred}/router', [PlanRedesControlador::class, 'usarEnRouter'])->name('plan.router');
    Route::post('/subredes/{subred}/reservas', [PlanRedesControlador::class, 'reservar'])->name('reservas.store');
    Route::delete('/reservas/{reserva}', [PlanRedesControlador::class, 'quitarReserva'])->name('reservas.destroy');
    Route::post('/subredes', [SubredControlador::class, 'store'])->name('subredes.store');
    Route::put('/subredes/{subred}', [SubredControlador::class, 'update'])->name('subredes.update');
    Route::delete('/subredes/{subred}', [SubredControlador::class, 'destroy'])->name('subredes.destroy');

    // Alertas de direccionamiento (RF-24).
    Route::get('/alertas', [AlertasControlador::class, 'index'])->name('alertas');

    // Configuración de red de un dispositivo (RF-23, RF-39, RF-40).
    Route::prefix('dispositivos/{dispositivo}')->name('dispositivos.')->group(function () {
        Route::get('/', [RedDispositivoControlador::class, 'show'])->name('show');
        Route::post('/interfaces', [RedDispositivoControlador::class, 'crearInterfaz'])->name('interfaces.store');
        Route::put('/interfaces/{interfaz}', [RedDispositivoControlador::class, 'editarInterfaz'])->whereNumber('interfaz')->name('interfaces.update');
        Route::delete('/interfaces/{interfaz}', [RedDispositivoControlador::class, 'eliminarInterfaz'])->whereNumber('interfaz')->name('interfaces.destroy');
        Route::put('/interfaces/{interfaz}/vlan', [RedDispositivoControlador::class, 'vlanPuerto'])->whereNumber('interfaz')->name('interfaces.vlan');
        Route::post('/interfaces/{interfaz}/ips', [RedDispositivoControlador::class, 'crearIp'])->whereNumber('interfaz')->name('ips.store');
        Route::put('/ips/{asignacion}', [RedDispositivoControlador::class, 'editarIp'])->whereNumber('asignacion')->name('ips.update');
        Route::delete('/ips/{asignacion}', [RedDispositivoControlador::class, 'eliminarIp'])->whereNumber('asignacion')->name('ips.destroy');
        Route::get('/interfaces/{interfaz}/sugerencia', [AlertasControlador::class, 'sugerencia'])->whereNumber('interfaz')->name('interfaces.sugerencia');
        Route::put('/interfaces/{interfaz}/gestion', [RedDispositivoControlador::class, 'gestion'])->whereNumber('interfaz')->name('interfaces.gestion');
    });
});

// Diagrama lógico del ambiente (RF-25).
Route::get('/topologia/ambientes/{ambiente}/logico', [DiagramaLogicoControlador::class, 'show'])->name('topologia.logico');
Route::put('/topologia/ambientes/{ambiente}/logico', [DiagramaLogicoControlador::class, 'update'])->name('topologia.logico.update');

// Enlaces del modo lógico, independientes del cableado físico.
Route::get('/topologia/dispositivos/{dispositivo}/puertos-logicos', [EnlaceLogicoControlador::class, 'puertos'])->name('topologia.puertos-logicos');
Route::post('/topologia/enlaces-logicos', [EnlaceLogicoControlador::class, 'store'])->name('topologia.enlaces-logicos.store');
Route::get('/topologia/enlaces-logicos/{enlace}', [EnlaceLogicoControlador::class, 'show'])->name('topologia.enlaces-logicos.show');
Route::put('/topologia/enlaces-logicos/{enlace}', [EnlaceLogicoControlador::class, 'update'])->name('topologia.enlaces-logicos.update');
Route::delete('/topologia/enlaces-logicos/{enlace}', [EnlaceLogicoControlador::class, 'destroy'])->name('topologia.enlaces-logicos.destroy');

// Wi-Fi: redes del router o AP y conexión de los clientes.
Route::get('/topologia/dispositivos/{dispositivo}/wifi', [WifiControlador::class, 'show'])->name('topologia.wifi');
Route::post('/topologia/dispositivos/{dispositivo}/wifi/redes', [WifiControlador::class, 'crearRed'])->name('topologia.wifi.redes.store');
Route::put('/topologia/dispositivos/{dispositivo}/wifi/conexion', [WifiControlador::class, 'conectar'])->name('topologia.wifi.conectar');
Route::delete('/topologia/dispositivos/{dispositivo}/wifi/conexion', [WifiControlador::class, 'desconectar'])->name('topologia.wifi.desconectar');
Route::put('/topologia/redes-inalambricas/{red}', [WifiControlador::class, 'editarRed'])->name('topologia.wifi.redes.update');
Route::delete('/topologia/redes-inalambricas/{red}', [WifiControlador::class, 'eliminarRed'])->name('topologia.wifi.redes.destroy');
Route::get('/topologia/redes-inalambricas/{red}/clave', [WifiControlador::class, 'clave'])->name('topologia.wifi.redes.clave');

// IP como en una red real: DHCP o estática por equipo; red LAN, DHCP y WAN del router.
Route::get('/topologia/dispositivos/{dispositivo}/ip', [IpControlador::class, 'show'])->name('topologia.ip');
Route::get('/topologia/dispositivos/{dispositivo}/ip/libres', [PlanRedesControlador::class, 'libres'])->name('topologia.ip.libres');
Route::put('/topologia/dispositivos/{dispositivo}/ip', [IpControlador::class, 'update'])->name('topologia.ip.update');
Route::put('/topologia/dispositivos/{dispositivo}/router', [IpControlador::class, 'guardarRouter'])->name('topologia.router.update');
Route::put('/topologia/dispositivos/{dispositivo}/ipv6', [IpControlador::class, 'updateIpv6'])->name('topologia.ipv6.update');
Route::put('/topologia/dispositivos/{dispositivo}/router/ipv6', [IpControlador::class, 'guardarRouterIpv6'])->name('topologia.router.ipv6.update');
Route::put('/topologia/dispositivos/{dispositivo}/mac', [IpControlador::class, 'anotarMac'])->name('topologia.mac.update');

// Prueba de conexión: si un equipo se comunica con otro o con internet según lo registrado; no envía nada a la red real.
Route::get('/topologia/ping/destinos', [PingControlador::class, 'destinos'])->name('topologia.ping.destinos');
Route::get('/topologia/dispositivos/{dispositivo}/ping', [PingControlador::class, 'probar'])->name('topologia.ping');

// VLAN de un equipo final y red de cada VLAN en un router.
Route::get('/topologia/dispositivos/{dispositivo}/vlan/plan', [VlanEquipoControlador::class, 'plan'])->name('topologia.vlan.plan');
Route::put('/topologia/dispositivos/{dispositivo}/vlan', [VlanEquipoControlador::class, 'update'])->name('topologia.vlan.update');
Route::get('/topologia/dispositivos/{dispositivo}/redes-vlan/{vlan}/sugerencia', [VlanEquipoControlador::class, 'sugerirRed'])->name('topologia.redes-vlan.sugerencia');
Route::put('/topologia/dispositivos/{dispositivo}/redes-vlan/{vlan}', [VlanEquipoControlador::class, 'guardarRed'])->name('topologia.redes-vlan.update');
Route::delete('/topologia/dispositivos/{dispositivo}/redes-vlan/{vlan}', [VlanEquipoControlador::class, 'eliminarRed'])->name('topologia.redes-vlan.destroy');
