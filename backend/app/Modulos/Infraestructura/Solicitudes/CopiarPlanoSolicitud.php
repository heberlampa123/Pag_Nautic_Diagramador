<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use App\Modulos\Infraestructura\Modelos\Piso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Copiar la disposición de otro piso que el usuario puede ver (RF-07).
 */
class CopiarPlanoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('editarPlano', $this->route('piso'));
    }

    public function rules(): array
    {
        return ['piso_id' => ['required', 'integer', 'exists:pisos,id']];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $origen = Piso::find($this->integer('piso_id'));
            if ($origen && ! $this->user()->can('view', $origen)) {
                $validator->errors()->add('piso_id', 'No tiene acceso a ese piso.');
            }
        }];
    }

    public function messages(): array
    {
        return ['piso_id.required' => 'Elija el piso de origen.', 'piso_id.exists' => 'El piso no existe.'];
    }
}
