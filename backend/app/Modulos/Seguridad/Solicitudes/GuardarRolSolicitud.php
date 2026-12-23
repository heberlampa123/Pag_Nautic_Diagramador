<?php

namespace App\Modulos\Seguridad\Solicitudes;

use App\Modulos\Seguridad\Modelos\Rol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarRolSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('rol') ? $this->user()->can('update', $this->route('rol')) : $this->user()->can('create', Rol::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:80', Rule::unique('roles', 'nombre')->ignore($this->route('rol')?->id)],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'permisos' => ['present', 'array'],
            'permisos.*' => ['string', 'distinct', 'exists:permisos,codigo'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre del rol.',
            'nombre.unique' => 'Ya existe un rol con ese nombre.',
            'permisos.present' => 'Indique los permisos del rol.',
            'permisos.*.exists' => 'Uno de los permisos no existe.',
        ];
    }
}
