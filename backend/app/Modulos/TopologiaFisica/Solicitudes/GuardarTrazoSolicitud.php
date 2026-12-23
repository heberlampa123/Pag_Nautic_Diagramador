<?php

namespace App\Modulos\TopologiaFisica\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/** Puntos de quiebre de un cable; la autorización la hace el controlador según la vista. */
class GuardarTrazoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'enlace' => ['required', 'string', 'max:255', 'regex:/^[cv][0-9-]+$/'],
            'puntos' => ['present', 'array', 'max:30'],
            'puntos.*.x' => ['required', 'numeric', 'between:-100000,100000'],
            'puntos.*.y' => ['required', 'numeric', 'between:-100000,100000'],
        ];
    }
}
