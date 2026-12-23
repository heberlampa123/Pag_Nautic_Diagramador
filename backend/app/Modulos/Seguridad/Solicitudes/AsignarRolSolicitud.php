<?php

namespace App\Modulos\Seguridad\Solicitudes;

use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rol de un usuario en un ámbito (RF-02).
 */
class AsignarRolSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('usuario'));
    }

    public function rules(): array
    {
        return [
            'rol_id' => ['required', 'integer', 'exists:roles,id'],
            'ambito_tipo' => ['required', Rule::in(ServicioAmbitos::TIPOS)],
            'ambito_id' => [
                Rule::requiredIf(fn () => $this->ambito_tipo !== 'institucion'),
                Rule::prohibitedIf(fn () => $this->ambito_tipo === 'institucion'),
                'nullable', 'integer',
                function (string $campo, mixed $valor, Closure $fallar) {
                    if (in_array($this->ambito_tipo, ServicioAmbitos::TIPOS, true) && $this->ambito_tipo !== 'institucion'
                        && ! app(ServicioAmbitos::class)->existe($this->ambito_tipo, (int) $valor)) {
                        $fallar('El ámbito elegido no existe o está dado de baja.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'rol_id.required' => 'Elija un rol.',
            'rol_id.exists' => 'El rol no existe.',
            'ambito_tipo.required' => 'Elija el tipo de ámbito.',
            'ambito_tipo.in' => 'Tipo de ámbito no válido.',
            'ambito_id.required' => 'Elija el ámbito.',
            'ambito_id.prohibited' => 'El ámbito institución no lleva un lugar específico.',
        ];
    }
}
