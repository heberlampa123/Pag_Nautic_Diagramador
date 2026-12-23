<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Ambiente de destino y, si se monta, rack y posición (CU-07). Exige permiso en el origen y en el destino.
 */
class CambiarUbicacionSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        Gate::forUser($this->user())->authorize('trasladar', [$this->route('dispositivo'), $this->integer('ambiente_id') ?: $this->route('dispositivo')->ambiente_id]);

        return true;
    }

    public function rules(): array
    {
        return [
            'ambiente_id' => ['required', 'integer', Rule::exists('ambientes', 'id')->whereNull('dado_de_baja_en')],
            'motivo' => ['required', 'string', 'max:500'],
            // Al soltarlo en el plano: posición dentro del ambiente de destino (RF-35).
            'plano_x' => ['nullable', 'integer', 'between:-20000,20000', 'required_with:plano_y'],
            'plano_y' => ['nullable', 'integer', 'between:-20000,20000', 'required_with:plano_x'],
        ] + ReglasMontaje::reglas();
    }

    public function messages(): array
    {
        return [
            'ambiente_id.required' => 'Elija el ambiente de destino.',
            'ambiente_id.exists' => 'El ambiente no existe o está dado de baja.',
            'motivo.required' => 'Indique el motivo.',
            'motivo.max' => 'El motivo admite hasta 500 caracteres.',
        ] + ReglasMontaje::mensajes();
    }
}
