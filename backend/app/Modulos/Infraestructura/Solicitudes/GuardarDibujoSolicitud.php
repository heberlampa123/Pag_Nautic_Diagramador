<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Dibujo del piso, con la versión que se editó. Las puertas y ventanas van sobre un muro:
 * `centro` es la distancia desde su primer extremo.
 */
class GuardarDibujoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('editarPlano', $this->route('piso'));
    }

    public function rules(): array
    {
        $coordenada = ['required', 'integer', 'between:-20000,20000'];

        return [
            'version' => ['required', 'integer'],
            // Un plano generado también acomoda los ambientes.
            ...GuardarPlanoSolicitud::posiciones(),
            'dibujo' => ['present', 'nullable', 'array'],
            'dibujo.mostrar_fondo' => ['required_with:dibujo', 'boolean'],
            'dibujo.muros' => ['exclude_if:dibujo,null', 'present', 'array', 'max:1000'],
            'dibujo.muros.*.id' => ['required', 'integer', 'min:1'],
            'dibujo.muros.*.x1' => $coordenada,
            'dibujo.muros.*.y1' => $coordenada,
            'dibujo.muros.*.x2' => $coordenada,
            'dibujo.muros.*.y2' => $coordenada,
            'dibujo.muros.*.exterior' => ['required', 'boolean'],
            'dibujo.aberturas' => ['exclude_if:dibujo,null', 'present', 'array', 'max:1000'],
            'dibujo.aberturas.*.id' => ['required', 'integer', 'min:1'],
            'dibujo.aberturas.*.muro' => ['required', 'integer'],
            'dibujo.aberturas.*.tipo' => ['required', Rule::in(['puerta', 'ventana'])],
            'dibujo.aberturas.*.centro' => ['required', 'integer', 'min:0'],
            'dibujo.aberturas.*.ancho' => ['required', 'integer', 'between:10,1000'],
            'dibujo.aberturas.*.giro' => ['required', 'integer', 'between:0,3'],
            'dibujo.escaleras' => ['exclude_if:dibujo,null', 'present', 'array', 'max:100'],
            'dibujo.escaleras.*.id' => ['required', 'integer', 'min:1'],
            'dibujo.escaleras.*.x' => $coordenada,
            'dibujo.escaleras.*.y' => $coordenada,
            'dibujo.escaleras.*.ancho' => ['required', 'integer', 'between:20,5000'],
            'dibujo.escaleras.*.alto' => ['required', 'integer', 'between:20,5000'],
            'dibujo.escaleras.*.giro' => ['required', 'integer', 'between:0,3'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('dibujo') === null) {
                return;
            }
            $ids = collect(['muros', 'aberturas', 'escaleras'])->flatMap(fn ($lista) => $this->input("dibujo.{$lista}"))->pluck('id');
            if ($ids->duplicates()->isNotEmpty()) {
                $validator->errors()->add('dibujo', 'El dibujo tiene elementos repetidos: recargue el plano.');
            }
            $largos = [];
            foreach ($this->input('dibujo.muros') as $m) {
                $largos[$m['id']] = hypot($m['x2'] - $m['x1'], $m['y2'] - $m['y1']);
                if ($largos[$m['id']] < 1) {
                    $validator->errors()->add('dibujo.muros', 'Un muro no tiene largo.');
                }
            }
            foreach ($this->input('dibujo.aberturas') as $a) {
                $largo = $largos[$a['muro']] ?? null;
                // Una unidad de margen: las posiciones se guardan redondeadas.
                if ($largo === null || $a['centro'] - $a['ancho'] / 2 < -1 || $largo + 1 < $a['centro'] + $a['ancho'] / 2) {
                    $validator->errors()->add('dibujo.aberturas', 'Una puerta o ventana está fuera de su muro.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'version.required' => 'Falta la versión del dibujo: recargue el plano.',
            'dibujo.muros.max' => 'El dibujo no puede pasar de 1000 muros.',
            'dibujo.aberturas.max' => 'El dibujo no puede pasar de 1000 puertas y ventanas.',
            'dibujo.escaleras.max' => 'El dibujo no puede pasar de 100 escaleras.',
        ];
    }

    /** Sin nada dibujado no se guarda un dibujo vacío. */
    public function dibujo(): ?array
    {
        $dibujo = $this->validated('dibujo');

        return $dibujo && ($dibujo['muros'] || $dibujo['escaleras']) ? $dibujo : null;
    }
}
