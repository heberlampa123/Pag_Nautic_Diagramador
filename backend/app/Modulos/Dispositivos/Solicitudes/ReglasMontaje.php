<?php

namespace App\Modulos\Dispositivos\Solicitudes;

/**
 * Rack, posición U inferior y unidades (RF-12). Que quepa y no se superponga lo valida el servicio, con el rack bloqueado.
 */
final class ReglasMontaje
{
    public static function reglas(): array
    {
        return [
            'rack_id' => ['nullable', 'integer'],
            'posicion_rack_u' => ['nullable', 'required_with:rack_id', 'integer', 'between:1,60'],
            'unidades_rack' => ['nullable', 'integer', 'between:1,60'],
        ];
    }

    public static function mensajes(): array
    {
        return [
            'rack_id.integer' => 'Elija un rack o gabinete.',
            'posicion_rack_u.required_with' => 'Elija la posición U.',
            'posicion_rack_u.integer' => 'Ingrese un número entero.',
            'posicion_rack_u.between' => 'La posición va de 1 a 60.',
            'unidades_rack.integer' => 'Ingrese un número entero.',
            'unidades_rack.between' => 'La altura va de 1 a 60 U.',
        ];
    }
}
