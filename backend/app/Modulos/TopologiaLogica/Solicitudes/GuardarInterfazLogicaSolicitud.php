<?php

namespace App\Modulos\TopologiaLogica\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

class GuardarInterfazLogicaSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('direccionar', $this->route('dispositivo'));
    }

    public function rules(): array
    {
        $editando = $this->route('interfaz') !== null;

        return [
            // El tipo se elige al crear; después no cambia.
            'tipo_logico' => [$editando ? 'prohibited' : 'required', 'in:vlan,subinterfaz,agregacion,loopback'],
            'nombre' => ['nullable', 'string', 'max:50'],
            'vlan_id' => ['nullable', 'integer', 'exists:vlans,id'],
            'padre_id' => [$editando ? 'prohibited' : 'nullable', 'integer'],
            'miembros' => ['sometimes', 'array', 'max:16'],
            'miembros.*' => ['integer'],
            'habilitada' => ['sometimes', 'boolean'],
            'es_gestion' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo_logico.required' => 'Elija el tipo de interfaz lógica.',
            'tipo_logico.in' => 'El tipo debe ser VLAN, subinterfaz, agregación o loopback.',
            'tipo_logico.prohibited' => 'El tipo de una interfaz lógica no cambia.',
            'padre_id.prohibited' => 'El puerto de una subinterfaz no cambia.',
            'nombre.max' => 'El nombre admite hasta 50 caracteres.',
            'vlan_id.exists' => 'La VLAN elegida no existe.',
        ];
    }
}
