<?php

namespace App\Modulos\TopologiaFisica\Solicitudes;

use App\Modulos\TopologiaFisica\Modelos\Conexion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos opcionales del cable, que se completan después de conectar (CU-09, paso 7).
 */
class DatosCableSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('conexiones.gestionar');
    }

    public function rules(): array
    {
        return self::reglas();
    }

    public function messages(): array
    {
        return self::mensajes();
    }

    public static function reglas(): array
    {
        return [
            'categoria_cable_id' => ['nullable', 'integer'],
            'tramo' => ['nullable', Rule::in(array_keys(Conexion::TRAMOS))],
            'etiqueta' => ['nullable', 'string', 'max:50'],
            'longitud_m' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'es_cruzado' => ['nullable', 'boolean'],
        ];
    }

    public static function mensajes(): array
    {
        return [
            'tramo.in' => 'Elija horizontal, troncal o parcheo.',
            'etiqueta.max' => 'La etiqueta admite hasta 50 caracteres.',
            'longitud_m.numeric' => 'La longitud es un número de metros.',
            'longitud_m.gt' => 'La longitud debe ser mayor que cero.',
            'longitud_m.max' => 'La longitud es demasiado grande.',
        ];
    }
}
