<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Con tipo_id se propone el nombre de un dispositivo, punto de red o rack; con objetivo=cable, una etiqueta.
 */
class ProponerNombreSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', ConvencionNombre::class);
    }

    public function rules(): array
    {
        return [
            'objetivo' => ['nullable', Rule::in(['cable'])],
            'tipo_id' => ['required_unless:objetivo,cable', 'integer', 'exists:tipos_dispositivo,id'],
            'ambiente_id' => ['required', 'integer', 'exists:ambientes,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo_id.required_unless' => 'Elija el tipo.',
            'tipo_id.exists' => 'El tipo no existe.',
            'ambiente_id.required' => 'Elija el ambiente.',
            'ambiente_id.exists' => 'El ambiente no existe.',
        ];
    }
}
