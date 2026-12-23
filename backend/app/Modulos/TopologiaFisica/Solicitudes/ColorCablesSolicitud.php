<?php

namespace App\Modulos\TopologiaFisica\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/** Color real de los cables de un enlace (más de uno si pasa por un patch panel); sin color vuelve al de su tipo. */
class ColorCablesSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('conexiones.gestionar');
    }

    public function rules(): array
    {
        return [
            'conexiones' => ['required', 'array', 'min:1', 'max:50'],
            'conexiones.*' => ['integer', 'distinct', 'exists:conexiones,id'],
            'color' => ['present', 'nullable', 'string', 'regex:/^#[0-9a-f]{6}$/i'],
        ];
    }

    public function messages(): array
    {
        return [
            'conexiones.required' => 'Elija al menos un cable.',
            'conexiones.*.exists' => 'El cable elegido no existe.',
            'color.regex' => 'Elija un color válido.',
        ];
    }
}
