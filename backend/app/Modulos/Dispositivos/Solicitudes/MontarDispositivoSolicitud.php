<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Montar, mover o desmontar (sin rack_id) en un rack del mismo ambiente, con su motivo (RF-12, RN-10).
 */
class MontarDispositivoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        // Montar o desmontar es ubicar un equipo ya registrado: lo hacen los técnicos (dispositivos.operar).
        return $this->user()->can('operar', $this->route('dispositivo'));
    }

    public function rules(): array
    {
        return ReglasMontaje::reglas() + ['motivo' => ['required', 'string', 'max:500']];
    }

    public function messages(): array
    {
        return ReglasMontaje::mensajes() + [
            'motivo.required' => 'Indique el motivo.',
            'motivo.max' => 'El motivo admite hasta 500 caracteres.',
        ];
    }
}
