<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Servicios\Mac;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Datos comunes del alta y la edición. Los atributos técnicos se validan según el tipo.
 */
abstract class SolicitudDispositivo extends FormRequest
{
    /** @var Collection<int, DefinicionAtributo>|null */
    private ?Collection $definiciones = null;

    /** Tipo del que salen los atributos técnicos. */
    abstract protected function tipo(): ?TipoDispositivo;

    /** Acepta AA:BB:CC:DD:EE:FF, AA-BB-…, AABB.CCDD.EEFF o sin separadores. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('direccion_mac'))) {
            $this->merge(['direccion_mac' => Mac::normalizar($this->input('direccion_mac')) ?? $this->input('direccion_mac')]);
        }
    }

    protected function reglasComunes(): array
    {
        $reglas = [
            'nombre' => ['required', 'string', 'max:80'],
            'codigo_patrimonial' => ['nullable', 'string', 'max:50'],
            'numero_serie' => ['nullable', 'string', 'max:100'],
            'direccion_mac' => ['nullable', 'string', Mac::FORMATO],
            'nombre_stack' => ['nullable', 'string', 'max:80'],
            'fecha_adquisicion' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'proveedor' => ['nullable', 'string', 'max:150'],
            'garantia_hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('fecha_adquisicion'), ['after_or_equal:fecha_adquisicion'])],
            'atributos' => ['nullable', 'array'],
            // Solo los racks y gabinetes tienen capacidad (RF-06).
            'capacidad_rack_u' => $this->tipo()?->es_rack
                ? ['required', 'integer', 'between:1,60']
                : ['prohibited'],
        ];
        foreach ($this->definiciones() as $a) {
            $reglas["atributos.{$a->clave}"] = [
                $a->obligatorio ? 'required' : 'nullable',
                ...match ($a->tipo_dato) {
                    'numero' => ['numeric'],
                    'entero' => ['integer'],
                    'booleano' => ['boolean'],
                    'fecha' => ['date_format:Y-m-d'],
                    'lista' => [Rule::in($a->opciones ?? [])],
                    default => ['string', 'max:255'],
                },
            ];
        }

        return $reglas;
    }

    public function messages(): array
    {
        $mensajes = [
            'nombre.required' => 'Ingrese el nombre.',
            'nombre.max' => 'El nombre admite hasta 80 caracteres.',
            'codigo_patrimonial.max' => 'El código admite hasta 50 caracteres.',
            'numero_serie.max' => 'La serie admite hasta 100 caracteres.',
            'direccion_mac.regex' => 'Ingrese una MAC válida, por ejemplo AA:BB:CC:DD:EE:FF.',
            'nombre_stack.max' => 'El stack admite hasta 80 caracteres.',
            'fecha_adquisicion.date_format' => 'Ingrese una fecha válida.',
            'fecha_adquisicion.before_or_equal' => 'La fecha de adquisición no puede ser futura.',
            'proveedor.max' => 'El proveedor admite hasta 150 caracteres.',
            'garantia_hasta.date_format' => 'Ingrese una fecha válida.',
            'garantia_hasta.after_or_equal' => 'La garantía no puede vencer antes de la adquisición.',
            'capacidad_rack_u.required' => 'Ingrese la capacidad en U.',
            'capacidad_rack_u.integer' => 'Ingrese un número entero.',
            'capacidad_rack_u.between' => 'La capacidad va de 1 a 60 U.',
            'capacidad_rack_u.prohibited' => 'Solo los racks y gabinetes tienen capacidad.',
        ];
        foreach ($this->definiciones() as $a) {
            $campo = "atributos.{$a->clave}";
            $mensajes["{$campo}.required"] = "Ingrese «{$a->etiqueta}»: es obligatorio.";
            $mensajes["{$campo}.numeric"] = 'Ingrese un número.';
            $mensajes["{$campo}.integer"] = 'Ingrese un número entero.';
            $mensajes["{$campo}.boolean"] = 'Elija sí o no.';
            $mensajes["{$campo}.date_format"] = 'Ingrese una fecha válida.';
            $mensajes["{$campo}.in"] = 'Elija una opción de la lista.';
            $mensajes["{$campo}.max"] = 'El valor admite hasta 255 caracteres.';
        }

        return $mensajes;
    }

    /** @return Collection<int, DefinicionAtributo> */
    private function definiciones(): Collection
    {
        return $this->definiciones ??= $this->tipo()?->atributos ?? collect();
    }
}
