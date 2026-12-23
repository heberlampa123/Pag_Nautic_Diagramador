<?php

namespace App\Modulos\Seguridad\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

class IniciarSesionSolicitud extends FormRequest
{
    public function rules(): array
    {
        return [
            'usuario' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario.required' => 'Ingrese su usuario.',
            'password.required' => 'Ingrese su contraseña.',
        ];
    }
}
