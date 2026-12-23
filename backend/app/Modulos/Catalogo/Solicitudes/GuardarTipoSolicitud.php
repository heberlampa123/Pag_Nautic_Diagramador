<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tipo con todos sus atributos, en el orden del formulario. Al editar, los atributos
 * con id se actualizan, los que no lo tienen se crean y los ausentes se quitan.
 */
class GuardarTipoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('tipo') ? 'update' : 'create', TipoDispositivo::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('prefijo_nombre'))) {
            $this->merge(['prefijo_nombre' => mb_strtoupper(trim($this->input('prefijo_nombre'))) ?: null]);
        }
    }

    public function rules(): array
    {
        $tipo = $this->route('tipo');

        return [
            'categoria_dispositivo_id' => ['required', 'integer', 'exists:categorias_dispositivo,id'],
            'nombre' => ['required', 'string', 'max:100', Rule::unique('tipos_dispositivo')->ignore($tipo)],
            'icono' => ['required', Rule::in(TipoDispositivo::ICONOS)],
            'es_pasivo' => ['required', 'boolean'],
            'es_rack' => ['required', 'boolean', Rule::prohibitedIf($this->boolean('es_pasivo') && $this->boolean('es_rack'))],
            'prefijo_nombre' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'atributos' => ['present', 'array', 'max:50'],
            'atributos.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('definiciones_atributo', 'id')->where('tipo_dispositivo_id', $tipo?->id)],
            'atributos.*.etiqueta' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'atributos.*.tipo_dato' => ['required', Rule::in(DefinicionAtributo::TIPOS_DATO)],
            'atributos.*.obligatorio' => ['required', 'boolean'],
            'atributos.*.opciones' => ['nullable', 'array', 'required_if:atributos.*.tipo_dato,lista'],
            'atributos.*.opciones.*' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'categoria_dispositivo_id.required' => 'Elija la categoría.',
            'categoria_dispositivo_id.exists' => 'La categoría no existe.',
            'nombre.required' => 'Ingrese el nombre del tipo.',
            'nombre.unique' => 'Ya existe un tipo con ese nombre.',
            'icono.required' => 'Elija un ícono.',
            'icono.in' => 'El ícono no está en la biblioteca.',
            'es_rack.prohibited' => 'Un tipo no puede ser pasivo y rack a la vez.',
            'prefijo_nombre.regex' => 'Use solo letras sin tilde y números.',
            'prefijo_nombre.max' => 'El prefijo admite hasta 10 caracteres.',
            'atributos.*.id.exists' => 'El atributo no pertenece a este tipo.',
            'atributos.*.etiqueta.required' => 'Ingrese el nombre del atributo.',
            'atributos.*.etiqueta.max' => 'El nombre admite hasta 100 caracteres.',
            'atributos.*.etiqueta.distinct' => 'El atributo está repetido.',
            'atributos.*.tipo_dato.required' => 'Elija el tipo de dato.',
            'atributos.*.tipo_dato.in' => 'Tipo de dato no válido.',
            'atributos.*.opciones.required_if' => 'Ingrese las opciones de la lista.',
            'atributos.*.opciones.*.max' => 'Cada opción admite hasta 100 caracteres.',
        ];
    }
}
