<?php

namespace App\Modulos\Organizacion\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UnidadRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'codigo' => $this->codigo,
            'activo' => $this->activo,
            'padre_id' => $this->padre_id,
            'subunidades_count' => $this->whenCounted('subunidades'),
            'custodios_count' => $this->whenCounted('custodios'),
            'ambientes_count' => $this->whenCounted('ambientes'),
        ];
    }
}
