<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use App\Modulos\Dispositivos\Servicios\Mac;
use Illuminate\Foundation\Http\FormRequest;

class EditarInterfazSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('dispositivo'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('direccion_mac'))) {
            $this->merge(['direccion_mac' => Mac::normalizar($this->input('direccion_mac')) ?? $this->input('direccion_mac')]);
        }
    }

    public function rules(): array
    {
        return [
            'transceptor' => ['nullable', 'string', 'max:80'],
            'habilitada' => ['required', 'boolean'],
            'direccion_mac' => ['sometimes', 'nullable', 'string', Mac::FORMATO],
        ];
    }

    public function messages(): array
    {
        return [
            'transceptor.max' => 'El transceptor admite hasta 80 caracteres.',
            'direccion_mac.regex' => 'Ingrese una MAC válida, por ejemplo AA:BB:CC:DD:EE:FF.',
            'habilitada.required' => 'Indique si el puerto está habilitado.',
        ];
    }
}
