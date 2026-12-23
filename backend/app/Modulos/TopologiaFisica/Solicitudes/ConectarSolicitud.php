<?php

namespace App\Modulos\TopologiaFisica\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cable y puertos de ambos extremos; el resto del cable es opcional (RF-18).
 * Los permisos en ambos ámbitos los verifica el servicio (RN-18).
 */
class ConectarSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('conexiones.gestionar');
    }

    public function rules(): array
    {
        return [
            'tipo_cable_id' => ['required', 'integer', 'exists:tipos_cable,id'],
            'a' => ['required', 'array'],
            'a.interfaz_id' => ['required', 'integer'],
            'a.cara' => ['nullable', Rule::in(['frontal', 'posterior'])],
            'b' => ['required', 'array'],
            'b.interfaz_id' => ['required', 'integer', 'different:a.interfaz_id'],
            'b.cara' => ['nullable', Rule::in(['frontal', 'posterior'])],
            'motivo' => ['nullable', 'string', 'max:500'],
        ] + DatosCableSolicitud::reglas();
    }

    public function messages(): array
    {
        return [
            'tipo_cable_id.required' => 'Elija el tipo de cable.',
            'tipo_cable_id.exists' => 'El tipo de cable no existe.',
            'a.interfaz_id.required' => 'Elija el puerto de origen.',
            'b.interfaz_id.required' => 'Elija el puerto de destino.',
            'b.interfaz_id.different' => 'Elija dos puertos distintos.',
            'a.cara.in' => 'Elija la cara frontal o posterior.',
            'b.cara.in' => 'Elija la cara frontal o posterior.',
        ] + DatosCableSolicitud::mensajes();
    }

    /** Sin el motivo: solo se usa al reemplazar. */
    public function datos(): array
    {
        return collect($this->validated())->except('motivo')->all();
    }
}
