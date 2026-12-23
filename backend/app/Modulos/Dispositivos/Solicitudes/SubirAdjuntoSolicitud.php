<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use App\Modulos\Dispositivos\Modelos\Adjunto;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Imagen o PDF de hasta 5 MB (RF-49). El tipo se verifica por el contenido, no por la extensión.
 */
class SubirAdjuntoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjuntar', $this->route('dispositivo'));
    }

    public function rules(): array
    {
        return ['archivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.Adjunto::TAMANO_KB]];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Elija un archivo.',
            'archivo.file' => 'Elija un archivo.',
            'archivo.uploaded' => 'No se pudo subir el archivo: no puede pasar de 5 MB.',
            'archivo.mimes' => 'Solo se admiten imágenes (JPG, PNG, WebP) o PDF.',
            'archivo.max' => 'El archivo no puede pasar de 5 MB.',
        ];
    }
}
