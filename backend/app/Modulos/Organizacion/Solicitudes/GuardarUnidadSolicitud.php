<?php

namespace App\Modulos\Organizacion\Solicitudes;

use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarUnidadSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('unidad') ? 'update' : 'create', UnidadOrganizacional::class);
    }

    protected function prepareForValidation(): void
    {
        foreach (['nombre', 'codigo'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => trim($this->input($campo)) === '' ? null : trim($this->input($campo))]);
            }
        }
    }

    public function rules(): array
    {
        $unidad = $this->route('unidad');
        $padreId = $this->input('padre_id');

        return [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('unidades_organizacionales')
                ->where(fn ($q) => $padreId ? $q->where('padre_id', $padreId) : $q->whereNull('padre_id'))
                ->ignore($unidad)],
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique('unidades_organizacionales')->ignore($unidad)],
            'padre_id' => ['nullable', 'integer', 'exists:unidades_organizacionales,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre de la unidad.',
            'nombre.unique' => 'Ya existe una unidad con ese nombre en el mismo nivel.',
            'codigo.unique' => 'Ya existe una unidad con ese código.',
            'padre_id.exists' => 'La unidad superior no existe.',
        ];
    }
}
