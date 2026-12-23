<?php

namespace App\Modulos\TopologiaLogica\Solicitudes;

use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarVlanSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('vlan') ? 'update' : 'create', Vlan::class);
    }

    public function rules(): array
    {
        /** @var Vlan|null $vlan */
        $vlan = $this->route('vlan');
        $dominio = $vlan?->dominio_direccionamiento_id ?? $this->input('dominio_direccionamiento_id');

        return [
            // El dominio se elige al crear; después no cambia.
            'dominio_direccionamiento_id' => [$vlan ? 'prohibited' : 'required', 'integer', 'exists:dominios_direccionamiento,id'],
            'numero' => [
                'required', 'integer', 'between:1,4094',
                Rule::unique('vlans')->where('dominio_direccionamiento_id', $dominio)->ignore($vlan),
            ],
            'nombre' => ['required', 'string', 'max:100'],
            // Sin color, la VLAN nueva toma el siguiente de la paleta.
            'color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9a-f]{6}$/i'],
        ];
    }

    public function messages(): array
    {
        return [
            'dominio_direccionamiento_id.required' => 'Elija el dominio de direccionamiento.',
            'dominio_direccionamiento_id.exists' => 'El dominio elegido no existe.',
            'dominio_direccionamiento_id.prohibited' => 'El dominio de una VLAN no cambia.',
            'numero.required' => 'Ingrese el número de VLAN.',
            'numero.between' => 'El número de VLAN va de 1 a 4094.',
            'numero.unique' => 'Ya existe una VLAN con ese número en el dominio.',
            'nombre.required' => 'Ingrese el nombre de la VLAN.',
            'color.required' => 'Elija el color de la VLAN.',
            'color.regex' => 'Elija un color válido.',
            'nombre.max' => 'El nombre admite hasta 100 caracteres.',
        ];
    }
}
