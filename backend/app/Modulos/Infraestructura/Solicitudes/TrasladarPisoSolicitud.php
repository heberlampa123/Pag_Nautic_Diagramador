<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Copiar la distribución o trasladar todo un piso a un piso vacío (existente o nuevo), o intercambiarlo con uno ocupado.
 * Exige gestionar la infraestructura en el origen y en el destino; trasladar o intercambiar, además, operar equipos en ambos.
 */
class TrasladarPisoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('piso'));
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('nuevo_piso')) && is_string($this->input('nuevo_piso.nombre'))) {
            $this->merge(['nuevo_piso' => ['nombre' => trim($this->input('nuevo_piso.nombre'))] + $this->input('nuevo_piso')]);
        }
    }

    public function rules(): array
    {
        return [
            'accion' => ['required', Rule::in(['copiar', 'trasladar', 'intercambiar'])],
            'destino_piso_id' => ['nullable', 'required_without:nuevo_piso', 'required_if:accion,intercambiar', 'integer', 'exists:pisos,id'],
            'nuevo_piso' => ['nullable', 'prohibited_if:accion,intercambiar', 'array'],
            'nuevo_piso.edificio_id' => ['required_with:nuevo_piso', 'integer', 'exists:edificios,id'],
            'nuevo_piso.nombre' => ['required_with:nuevo_piso', 'string', 'max:100'],
            'nuevo_piso.nivel' => [
                'required_with:nuevo_piso', 'integer', 'between:-10,200',
                Rule::unique('pisos', 'nivel')->where('edificio_id', $this->integer('nuevo_piso.edificio_id')),
            ],
            'motivo' => ['nullable', 'required_unless:accion,copiar', 'string', 'max:500'],
            'renombrar' => ['boolean'],
            'dar_de_baja_origen' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $usuario = $this->user();
            $origen = $this->route('piso');
            [$nivel, $id, $puede] = $this->filled('nuevo_piso')
                ? [Edificio::NIVEL, $this->integer('nuevo_piso.edificio_id'), $usuario->can('create', [Piso::class, Edificio::find($this->integer('nuevo_piso.edificio_id'))])]
                : [Piso::NIVEL, $this->integer('destino_piso_id'), $usuario->can('update', Piso::find($this->integer('destino_piso_id')))];
            if (! $puede) {
                $validator->errors()->add('destino_piso_id', 'No puede gestionar el piso destino.');
            }
            if ($this->input('accion') !== 'copiar'
                && (! $usuario->tienePermisoEn('dispositivos.operar', Piso::NIVEL, $origen->id) || ! $usuario->tienePermisoEn('dispositivos.operar', $nivel, $id))) {
                $validator->errors()->add('accion', 'Mover los equipos requiere el permiso de operar dispositivos en ambos pisos.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'destino_piso_id.required_without' => 'Elija el piso destino o cree uno nuevo.',
            'nuevo_piso.nombre.required_with' => 'Ingrese el nombre del piso nuevo.',
            'nuevo_piso.nivel.required_with' => 'Ingrese el nivel del piso nuevo.',
            'nuevo_piso.nivel.unique' => 'Ya existe un piso con ese nivel en el edificio.',
            'motivo.required_unless' => 'Indique el motivo del traslado.',
            'destino_piso_id.required_if' => 'Elija el piso con el que se intercambia.',
            'nuevo_piso.prohibited_if' => 'Solo se intercambia con un piso existente.',
        ];
    }
}
