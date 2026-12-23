<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use Illuminate\Foundation\Http\FormRequest;

class FusionarModeloSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('validar', ModeloDispositivo::class);
    }

    public function rules(): array
    {
        return ['destino_id' => ['required', 'integer', 'exists:modelos_dispositivo,id']];
    }

    public function messages(): array
    {
        return [
            'destino_id.required' => 'Elija el modelo correcto.',
            'destino_id.exists' => 'El modelo no existe.',
        ];
    }
}
