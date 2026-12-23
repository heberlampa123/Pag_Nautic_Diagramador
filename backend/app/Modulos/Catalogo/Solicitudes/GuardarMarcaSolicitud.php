<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\Fabricante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarMarcaSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('marca') ? 'update' : 'create', Fabricante::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100', Rule::unique('fabricantes')->ignore($this->route('marca'))],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre de la marca.',
            'nombre.max' => 'El nombre admite hasta 100 caracteres.',
            'nombre.unique' => 'Ya existe una marca con ese nombre.',
        ];
    }
}
