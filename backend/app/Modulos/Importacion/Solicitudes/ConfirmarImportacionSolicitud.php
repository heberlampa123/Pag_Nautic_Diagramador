<?php

namespace App\Modulos\Importacion\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/**
 * La revisión que se confirma y qué hacer con cada conflicto (fila => actualizar u omitir).
 */
class ConfirmarImportacionSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('importacion.ejecutar');
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'decisiones' => ['nullable', 'array'],
            'decisiones.*' => ['in:actualizar,omitir'],
        ];
    }

    public function messages(): array
    {
        return [
            'token.required' => 'Primero revise el archivo.',
            'decisiones.*.in' => 'Elija actualizar u omitir.',
        ];
    }
}
