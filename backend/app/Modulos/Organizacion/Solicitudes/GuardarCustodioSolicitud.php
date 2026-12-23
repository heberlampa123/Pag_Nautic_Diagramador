<?php

namespace App\Modulos\Organizacion\Solicitudes;

use App\Modulos\Organizacion\Modelos\Custodio;
use Illuminate\Foundation\Http\FormRequest;

class GuardarCustodioSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('custodio') ? 'update' : 'create', Custodio::class);
    }

    protected function prepareForValidation(): void
    {
        foreach (['nombre_completo', 'cargo'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => trim($this->input($campo)) === '' ? null : trim($this->input($campo))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'unidad_organizacional_id' => ['required', 'integer', 'exists:unidades_organizacionales,id'],
            'nombre_completo' => ['required', 'string', 'max:150'],
            'cargo' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'unidad_organizacional_id.required' => 'Elija la unidad.',
            'unidad_organizacional_id.exists' => 'La unidad no existe.',
            'nombre_completo.required' => 'Ingrese el nombre completo.',
        ];
    }
}
