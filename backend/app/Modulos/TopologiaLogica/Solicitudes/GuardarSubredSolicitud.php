<?php

namespace App\Modulos\TopologiaLogica\Solicitudes;

use App\Modulos\TopologiaLogica\Modelos\Subred;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarSubredSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('subred') ? 'update' : 'create', Subred::class);
    }

    public function rules(): array
    {
        /** @var Subred|null $subred */
        $subred = $this->route('subred');
        $dominio = $subred?->dominio_direccionamiento_id ?? $this->input('dominio_direccionamiento_id');

        return [
            'dominio_direccionamiento_id' => [$subred ? 'prohibited' : 'required', 'integer', 'exists:dominios_direccionamiento,id'],
            // La VLAN es del mismo dominio que la subred (C-03).
            'vlan_id' => ['nullable', 'integer', Rule::exists('vlans', 'id')->where('dominio_direccionamiento_id', $dominio)],
            'red' => ['required', 'string', 'max:18'],
            'puerta_enlace' => ['nullable', 'ipv4'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'rangos' => ['sometimes', 'array', 'max:10'],
            'rangos.*.ip_inicio' => ['required', 'ipv4'],
            'rangos.*.ip_fin' => ['required', 'ipv4'],
            'rangos.*.servidor_dispositivo_id' => ['nullable', 'integer', 'exists:dispositivos,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'dominio_direccionamiento_id.required' => 'Elija el dominio de direccionamiento.',
            'dominio_direccionamiento_id.prohibited' => 'El dominio de una subred no cambia.',
            'vlan_id.exists' => 'La VLAN debe ser del mismo dominio que la subred.',
            'red.required' => 'Ingrese la red, ej. 192.168.10.0/24.',
            'puerta_enlace.ipv4' => 'La puerta de enlace debe ser una dirección IPv4.',
            'rangos.*.ip_inicio.required' => 'Ingrese la primera dirección del rango.',
            'rangos.*.ip_inicio.ipv4' => 'La primera dirección del rango debe ser IPv4.',
            'rangos.*.ip_fin.required' => 'Ingrese la última dirección del rango.',
            'rangos.*.ip_fin.ipv4' => 'La última dirección del rango debe ser IPv4.',
            'rangos.*.servidor_dispositivo_id.exists' => 'El servidor DHCP elegido no existe.',
        ];
    }
}
