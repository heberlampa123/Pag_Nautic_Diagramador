<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Posición y tamaño de los contenedores del plano, con la versión que se editó (RN-34).
 */
class GuardarPlanoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('editarPlano', $this->route('piso'));
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            ...self::posiciones(),
            'ambientes' => ['present', 'array', 'max:500'],
            'fondo' => ['sometimes', 'nullable', 'array'],
            'fondo.x' => ['required_with:fondo', 'integer', 'between:-20000,20000'],
            'fondo.y' => ['required_with:fondo', 'integer', 'between:-20000,20000'],
            'fondo.ancho' => ['required_with:fondo', 'integer', 'between:100,20000'],
        ];
    }

    /** Lugares de ambientes y equipos, iguales al guardar un plano generado. */
    public static function posiciones(): array
    {
        return [
            'ambientes' => ['sometimes', 'array', 'max:500'],
            'ambientes.*.id' => ['required', 'integer', 'distinct'],
            'ambientes.*.x' => ['required', 'integer', 'between:-20000,20000'],
            'ambientes.*.y' => ['required', 'integer', 'between:-20000,20000'],
            'ambientes.*.ancho' => ['required', 'integer', 'between:80,5000'],
            'ambientes.*.alto' => ['required', 'integer', 'between:60,5000'],
            'dispositivos' => ['sometimes', 'array', 'max:3000'],
            'dispositivos.*.id' => ['required', 'integer', 'distinct'],
            'dispositivos.*.x' => ['required', 'integer', 'between:-20000,20000'],
            'dispositivos.*.y' => ['required', 'integer', 'between:-20000,20000'],
        ];
    }

    public function messages(): array
    {
        return [
            'version.required' => 'Falta la versión del plano: recárguelo.',
            'ambientes.present' => 'Faltan los ambientes del plano.',
            'ambientes.*.ancho.between' => 'Un contenedor es demasiado angosto o ancho.',
            'ambientes.*.alto.between' => 'Un contenedor es demasiado bajo o alto.',
            'fondo.ancho.between' => 'La imagen de fondo es demasiado chica o grande.',
        ];
    }
}
