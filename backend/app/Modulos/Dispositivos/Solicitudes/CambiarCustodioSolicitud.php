<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CambiarCustodioSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('operar', $this->route('dispositivo'));
    }

    public function rules(): array
    {
        return [
            'custodio_id' => ['nullable', 'integer', Rule::exists('custodios', 'id')->where('activo', true)],
            'motivo' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'custodio_id.exists' => 'El custodio no existe o está inactivo.',
            'motivo.required' => 'Indique el motivo.',
            'motivo.max' => 'El motivo admite hasta 500 caracteres.',
        ];
    }
}
