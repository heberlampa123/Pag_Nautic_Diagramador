<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Validation\Rule;

class GuardarAmbienteSolicitud extends SolicitudLugar
{
    protected function claseLugar(): string
    {
        return Ambiente::class;
    }

    protected function parametroLugar(): string
    {
        return 'ambiente';
    }

    protected function parametroPadre(): ?string
    {
        return $this->lugar() ? null : 'piso';
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('ambientes')->where('piso_id', $this->padre()?->id)->ignore($this->lugar())],
            'codigo' => ['nullable', 'string', 'max:30'],
            'tipo_ambiente_id' => ['required', 'integer', 'exists:tipos_ambiente,id'],
            'es_tecnico_principal' => ['sometimes', 'boolean'],
            'unidad_organizacional_id' => ['nullable', 'integer', Rule::exists('unidades_organizacionales', 'id')->where('activo', true)],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'unidad_organizacional_id.exists' => 'La unidad no existe o está inactiva.'];
    }
}
