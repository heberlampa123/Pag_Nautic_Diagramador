<?php

namespace App\Modulos\Seguridad\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

class RevocarPermisoExcepcionalSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('permisoExcepcional'));
    }

    public function rules(): array
    {
        return [
            'motivo_revocacion' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo_revocacion.required' => 'Indique el motivo de la revocación.',
            'motivo_revocacion.min' => 'Describa el motivo con al menos 10 caracteres.',
        ];
    }
}
