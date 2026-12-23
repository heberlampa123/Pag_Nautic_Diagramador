<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarCategoriaSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('categoria') ? 'update' : 'create', CategoriaDispositivo::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100', Rule::unique('categorias_dispositivo')->ignore($this->route('categoria'))],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre de la categoría.',
            'nombre.unique' => 'Ya existe una categoría con ese nombre.',
        ];
    }
}
