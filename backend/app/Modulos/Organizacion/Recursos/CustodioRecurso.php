<?php

namespace App\Modulos\Organizacion\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustodioRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre_completo' => $this->nombre_completo,
            'cargo' => $this->cargo,
            'activo' => $this->activo,
            'equipos_count' => $this->whenCounted('equipos'),
            'unidad' => [
                'id' => $this->unidad->id,
                'nombre' => $this->unidad->nombre,
                'activo' => $this->unidad->activo,
            ],
        ];
    }
}
