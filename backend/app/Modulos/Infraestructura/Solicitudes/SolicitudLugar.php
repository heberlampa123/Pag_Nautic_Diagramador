<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base de las solicitudes de alta y edición de lugares: el permiso se verifica
 * antes que los datos (403 antes que 422).
 */
abstract class SolicitudLugar extends FormRequest
{
    abstract protected function claseLugar(): string;

    abstract protected function parametroLugar(): string;

    protected function parametroPadre(): ?string
    {
        return null;
    }

    /** El lugar que se edita, o null si se crea. */
    protected function lugar(): ?Model
    {
        return $this->route($this->parametroLugar());
    }

    protected function padre(): ?Model
    {
        return $this->parametroPadre() ? $this->route($this->parametroPadre()) : $this->lugar()?->padre;
    }

    public function authorize(): bool
    {
        return $this->lugar()
            ? $this->user()->can('update', $this->lugar())
            : $this->user()->can('create', [$this->claseLugar(), $this->padre()]);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(['nombre', 'codigo', 'direccion'])
            ->filter(fn ($c) => is_string($this->input($c)))
            ->mapWithKeys(fn ($c) => [$c => trim($this->input($c)) === '' ? null : trim($this->input($c))])
            ->all());
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre.',
            'nombre.unique' => 'Ya existe uno con ese nombre aquí.',
            'codigo.required' => 'Ingrese el código.',
            'codigo.unique' => 'Ya existe uno con ese código aquí.',
            'nivel.required' => 'Ingrese el nivel.',
            'nivel.integer' => 'El nivel debe ser un número entero (ej. -1 sótano, 0 planta baja).',
            'nivel.unique' => 'Ya existe un piso con ese nivel en el edificio.',
            'tipo_ambiente_id.required' => 'Elija el tipo de ambiente.',
            'tipo_ambiente_id.exists' => 'El tipo de ambiente no existe.',
        ];
    }
}
