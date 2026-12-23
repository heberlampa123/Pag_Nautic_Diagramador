<?php

namespace App\Modulos\Seguridad\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Cambio de la contraseña propia: exige la actual (RF-01) y
 * mínimo 8 caracteres con letras y números (RNF-03).
 */
class CambiarPasswordSolicitud extends FormRequest
{
    public function rules(): array
    {
        return [
            'password_actual' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:password_actual', Password::min(8)->letters()->numbers()],
        ];
    }

    public function messages(): array
    {
        return [
            'password_actual.required' => 'Ingrese su contraseña actual.',
            'password_actual.current_password' => 'La contraseña actual no es correcta.',
            'password.required' => 'Ingrese la nueva contraseña.',
            'password.confirmed' => 'La confirmación no coincide.',
            'password.different' => 'La nueva contraseña debe ser distinta de la actual.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.letters' => 'La contraseña debe contener al menos una letra.',
            'password.numbers' => 'La contraseña debe contener al menos un número.',
        ];
    }
}
