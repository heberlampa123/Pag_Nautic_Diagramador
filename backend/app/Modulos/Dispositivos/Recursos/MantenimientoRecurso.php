<?php

namespace App\Modulos\Dispositivos\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MantenimientoRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'tipo_ejecutor' => $this->tipo_ejecutor,
            'proveedor' => $this->proveedor,
            'fecha_inicio' => $this->fecha_inicio->toDateString(),
            'fecha_fin' => $this->fecha_fin?->toDateString(),
            'descripcion' => $this->descripcion,
            'resultado' => $this->resultado,
            'responsable' => $this->responsable?->nombre,
            'adjuntos' => AdjuntoRecurso::collection($this->whenLoaded('adjuntos')),
        ];
    }
}
