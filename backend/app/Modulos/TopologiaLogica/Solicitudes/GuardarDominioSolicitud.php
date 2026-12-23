<?php

namespace App\Modulos\TopologiaLogica\Solicitudes;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarDominioSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('dominio') ? 'update' : 'create', DominioDireccionamiento::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100', Rule::unique('dominios_direccionamiento')->ignore($this->route('dominio'))],
            'por_defecto' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre del dominio.',
            'nombre.max' => 'El nombre admite hasta 100 caracteres.',
            'nombre.unique' => 'Ya existe un dominio con ese nombre.',
        ];
    }
}
