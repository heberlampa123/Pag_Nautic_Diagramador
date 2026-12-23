<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Validation\Rule;

/**
 * Alta (CU-05): además de los datos comunes, modelo, ubicación, estado, custodio y, si se monta, rack y posición.
 * Sin ambiente, el equipo queda «por ubicar»: nombre, estado y montaje se asignan al ubicarlo en el diagramador.
 */
class RegistrarDispositivoSolicitud extends SolicitudDispositivo
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [Dispositivo::class, $this->integer('ambiente_id') ?: null]);
    }

    protected function tipo(): ?TipoDispositivo
    {
        return ModeloDispositivo::with('tipo.atributos')->find($this->integer('modelo_dispositivo_id'))?->tipo;
    }

    public function rules(): array
    {
        $reglas = [
            'modelo_dispositivo_id' => ['required', 'integer', 'exists:modelos_dispositivo,id'],
            'ambiente_id' => ['nullable', 'integer', Rule::exists('ambientes', 'id')->whereNull('dado_de_baja_en')],
            'estado' => ['required_with:ambiente_id', 'nullable', Rule::in(Dispositivo::ESTADOS_ALTA)],
            'custodio_id' => ['nullable', 'integer', Rule::exists('custodios', 'id')->where('activo', true)],
        ] + ReglasMontaje::reglas() + $this->reglasComunes();
        // Por ubicar: el nombre lo pone la nomenclatura al ubicarlo.
        $reglas['nombre'] = ['required_with:ambiente_id', 'nullable', 'string', 'max:80'];

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'modelo_dispositivo_id.required' => 'Elija el modelo.',
            'modelo_dispositivo_id.exists' => 'El modelo no existe.',
            'ambiente_id.required' => 'Elija el ambiente.',
            'ambiente_id.exists' => 'El ambiente no existe o está dado de baja.',
            'estado.required_with' => 'Elija el estado.',
            'nombre.required_with' => 'Ingrese el nombre.',
            'estado.in' => 'Estado no válido.',
            'custodio_id.exists' => 'El custodio no existe o está inactivo.',
        ] + ReglasMontaje::mensajes() + parent::messages();
    }
}
