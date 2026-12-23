<?php

namespace App\Modulos\Catalogo\Recursos;

use App\Modulos\Catalogo\Modelos\PlantillaPuerto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModeloRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'unidades_rack' => $this->unidades_rack,
            'estado_revision' => $this->estado_revision,
            'tipo' => ['id' => $this->tipo->id, 'nombre' => $this->tipo->nombre, 'icono' => $this->tipo->icono],
            'marca' => ['id' => $this->fabricante->id, 'nombre' => $this->fabricante->nombre],
            'puertos_count' => $this->whenCounted('puertos'),
            'dispositivos_count' => $this->whenCounted('dispositivos'),
            'creado_por' => $this->whenLoaded('creador', fn () => $this->creador?->nombre),
            'puertos' => $this->whenLoaded('puertos', fn () => $this->puertos->map(fn (PlantillaPuerto $p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'posicion' => $p->posicion,
                'medio' => $p->medio,
                'tiene_caras' => $p->tiene_caras,
            ])),
        ];
    }
}
