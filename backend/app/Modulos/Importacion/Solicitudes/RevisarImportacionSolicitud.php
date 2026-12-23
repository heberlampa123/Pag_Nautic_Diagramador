<?php

namespace App\Modulos\Importacion\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Archivo Excel (la plantilla) o CSV de hasta 2 MB.
 */
class RevisarImportacionSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('importacion.ejecutar');
    }

    public function rules(): array
    {
        return ['archivo' => ['required', 'file', 'extensions:xlsx,csv', 'max:2048']];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Elija el archivo.',
            'archivo.file' => 'Elija el archivo.',
            'archivo.extensions' => 'Use la plantilla de Excel (.xlsx) o un archivo CSV.',
            'archivo.max' => 'El archivo no puede pasar de 2 MB.',
        ];
    }
}
