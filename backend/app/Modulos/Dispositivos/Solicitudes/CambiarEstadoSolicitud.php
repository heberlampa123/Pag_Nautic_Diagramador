<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Nuevo estado con su motivo; en la baja, la referencia del trámite de activos fijos si existe (RN-37).
 */
class CambiarEstadoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('operar', $this->route('dispositivo'));
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(array_keys(Dispositivo::TRANSICIONES))],
            'motivo' => ['required', 'string', 'max:500'],
            'referencia_baja' => ['nullable', 'string', 'max:100', Rule::prohibitedIf($this->input('estado') !== Dispositivo::DADO_DE_BAJA)],
        ];
    }

    public function messages(): array
    {
        return [
            'estado.required' => 'Elija el nuevo estado.',
            'estado.in' => 'Estado no válido.',
            'motivo.required' => 'Indique el motivo.',
            'motivo.max' => 'El motivo admite hasta 500 caracteres.',
            'referencia_baja.max' => 'La referencia admite hasta 100 caracteres.',
            'referencia_baja.prohibited' => 'La referencia del trámite solo se indica en la baja.',
        ];
    }
}
