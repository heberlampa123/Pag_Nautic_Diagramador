<?php

namespace App\Modulos\TopologiaFisica\Solicitudes;

use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GuardarTipoCableSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->route('tipoCable') ? 'update' : 'create', TipoCable::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:80', Rule::unique('tipos_cable')->ignore($this->route('tipoCable'))],
            'medio' => ['required', Rule::in(array_keys(TipoCable::MEDIOS))],
            'categorias' => ['present', 'array', 'max:30'],
            'categorias.*.id' => ['nullable', 'integer'],
            'categorias.*.nombre' => ['required', 'string', 'max:50'],
        ];
    }

    /** Sin categorías repetidas (sin distinguir mayúsculas). */
    public function after(): array
    {
        return [function (Validator $validator) {
            $nombres = collect($this->input('categorias', []))->map(fn ($c) => mb_strtolower(trim($c['nombre'] ?? '')))->filter();
            if ($nombres->duplicates()->isNotEmpty()) {
                $validator->errors()->add('categorias', 'Hay categorías repetidas.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese el nombre del tipo de cable.',
            'nombre.max' => 'El nombre admite hasta 80 caracteres.',
            'nombre.unique' => 'Ya existe un tipo de cable con ese nombre.',
            'medio.required' => 'Elija el medio.',
            'medio.in' => 'Elija cobre, fibra o consola.',
            'categorias.present' => 'Indique las categorías (puede no tener ninguna).',
            'categorias.max' => 'Admite hasta 30 categorías.',
            'categorias.*.nombre.required' => 'Ingrese el nombre de cada categoría.',
            'categorias.*.nombre.max' => 'El nombre de la categoría admite hasta 50 caracteres.',
        ];
    }
}
