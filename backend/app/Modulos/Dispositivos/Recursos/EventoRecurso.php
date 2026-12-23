<?php

namespace App\Modulos\Dispositivos\Recursos;

use App\Modulos\Dispositivos\Servicios\DescripcionEvento;
use App\Modulos\Organizacion\Modelos\Custodio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventoRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        $veCustodios = $request->user()->can('viewAny', Custodio::class);

        return [
            'id' => $this->id,
            'tipo_evento' => $this->tipo_evento,
            'descripcion' => DescripcionEvento::texto($this->resource, $veCustodios),
            'ocurrido_en' => $this->ocurrido_en->toIso8601String(),
            'realizado_por' => $this->autor?->nombre,
            'motivo' => $this->motivo,
            'ambiente_origen' => DescripcionEvento::lugar($this->ambienteOrigen),
            'ambiente_destino' => DescripcionEvento::lugar($this->ambienteDestino),
            'estado_anterior' => $this->estado_anterior,
            'estado_nuevo' => $this->estado_nuevo,
            // Dato personal: solo para quien gestiona o asigna custodios.
            'custodio_anterior' => $this->when($veCustodios, fn () => $this->custodioAnterior?->nombre_completo),
            'custodio_nuevo' => $this->when($veCustodios, fn () => $this->custodioNuevo?->nombre_completo),
            'datos' => $this->datos,
        ];
    }
}
