<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Imagen de fondo del plano: PNG o JPG de hasta 10 MB (RF-07).
 * Un PDF llega ya convertido en imagen (su primera página) desde el navegador.
 */
class FondoPlanoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('editarPlano', $this->route('piso'));
    }

    public function rules(): array
    {
        return ['archivo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:10240']];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Elija la imagen.',
            'archivo.file' => 'Elija la imagen.',
            'archivo.mimes' => 'Use una imagen PNG o JPG, o un PDF.',
            'archivo.max' => 'El archivo no puede pasar de 10 MB.',
        ];
    }
}
