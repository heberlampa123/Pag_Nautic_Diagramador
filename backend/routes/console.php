<?php

use App\Modulos\Seguridad\Servicios\ServicioPermisosExcepcionales;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-31: los permisos excepcionales dejan de aplicarse solos al vencer; esto lo registra en la auditoría.
Artisan::command('seguridad:registrar-vencidos', function (ServicioPermisosExcepcionales $servicio) {
    $this->info($servicio->registrarVencidos().' permiso(s) excepcional(es) vencido(s) registrado(s).');
})->purpose('Registra en la auditoría los permisos excepcionales vencidos');

Schedule::command('seguridad:registrar-vencidos')->everyFifteenMinutes();
