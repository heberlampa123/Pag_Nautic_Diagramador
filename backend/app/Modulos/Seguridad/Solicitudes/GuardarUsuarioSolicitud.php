<?php

namespace App\Modulos\Seguridad\Solicitudes;

use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de un usuario. La contraseña temporal la genera el sistema.
 */
class GuardarUsuarioSolicitud extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'usuario' => is_string($this->usuario) ? mb_strtolower(trim($this->usuario)) : $this->usuario,
            'correo' => is_string($this->correo) && trim($this->correo) !== '' ? mb_strtolower(trim($this->correo)) : null,
        ]);
    }

    public function authorize(): bool
    {
        return $this->route('usuario') ? $this->user()->can('update', $this->route('usuario')) : $this->user()->can('create', Usuario::class);
    }

    public function rules(): array
    {
        $id = $this->route('usuario')?->id;

        return [
            'nombre' => ['required', 'string', 'max:150'],
            'usuario' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', Rule::unique('usuarios', 'usuario')->ignore($id)],
            'correo' => ['nullable', 'email', 'max:150', Rule::unique('usuarios', 'correo')->ignore($id)],
            'password' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre.',
            'usuario.required' => 'Ingrese el usuario.',
            'usuario.min' => 'El usuario debe tener al menos 3 caracteres.',
            'usuario.regex' => 'El usuario solo puede tener letras minúsculas, números, punto, guion y guion bajo.',
            'usuario.unique' => 'Ese usuario ya existe.',
            'correo.email' => 'El correo no es válido.',
            'correo.unique' => 'Ese correo ya está registrado.',
            'password.prohibited' => 'La contraseña la genera el sistema: use «Restablecer contraseña».',
        ];
    }
}
