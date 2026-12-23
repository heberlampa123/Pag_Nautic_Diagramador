<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\PlantillaPuerto;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Modelo con todos sus puertos, en orden físico. Las caras no se envían: las define el tipo.
 */
class GuardarModeloSolicitud extends FormRequest
{
    /**
     * El permiso se verifica antes que los datos (403 antes que 422).
     * Quien valida corrige los modelos por revisar; un técnico crea modelos que quedan por revisar.
     */
    public function authorize(): bool
    {
        $usuario = $this->user();
        $modelo = $this->route('modelo');
        if ($modelo) {
            return $usuario->can('update', ModeloDispositivo::class)
                || ($modelo->estaPorRevisar() && $usuario->can('validar', ModeloDispositivo::class));
        }

        return $usuario->can('create', ModeloDispositivo::class) || $usuario->can('crearPorRevisar', ModeloDispositivo::class);
    }

    public function rules(): array
    {
        $esRack = fn (): bool => TipoDispositivo::whereKey($this->integer('tipo_dispositivo_id'))->where('es_rack', true)->exists();

        return [
            'tipo_dispositivo_id' => ['required', 'integer', 'exists:tipos_dispositivo,id'],
            'fabricante_id' => ['required', 'integer', 'exists:fabricantes,id'],
            'nombre' => [
                'required', 'string', 'max:150',
                Rule::unique('modelos_dispositivo')->where('fabricante_id', $this->integer('fabricante_id'))->ignore($this->route('modelo')),
            ],
            'unidades_rack' => ['nullable', 'integer', 'between:1,60', Rule::prohibitedIf($esRack)],
            'puertos' => ['present', 'array', 'max:400'],
            'puertos.*.nombre' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'puertos.*.medio' => ['required', Rule::in(PlantillaPuerto::MEDIOS)],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo_dispositivo_id.required' => 'Elija el tipo.',
            'tipo_dispositivo_id.exists' => 'El tipo no existe.',
            'fabricante_id.required' => 'Elija la marca.',
            'fabricante_id.exists' => 'La marca no existe.',
            'nombre.required' => 'Ingrese el nombre del modelo.',
            'nombre.max' => 'El nombre admite hasta 150 caracteres.',
            'nombre.unique' => 'La marca ya tiene un modelo con ese nombre.',
            'unidades_rack.integer' => 'Ingrese un número entero.',
            'unidades_rack.between' => 'La altura va de 1 a 60 U.',
            'unidades_rack.prohibited' => 'Un rack no se monta dentro de otro: no lleva altura en U.',
            'puertos.present' => 'Indique los puertos del modelo.',
            'puertos.max' => 'Un modelo admite hasta 400 puertos.',
            'puertos.*.nombre.required' => 'Ingrese el nombre del puerto.',
            'puertos.*.nombre.max' => 'El nombre admite hasta 50 caracteres.',
            'puertos.*.nombre.distinct' => 'El puerto está repetido.',
            'puertos.*.medio.required' => 'Elija el medio.',
            'puertos.*.medio.in' => 'Medio no válido.',
        ];
    }
}
