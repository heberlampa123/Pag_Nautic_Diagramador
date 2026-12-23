<?php

namespace App\Modulos\Seguridad\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RolRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'es_sistema' => $this->es_sistema,
            'permisos_count' => $this->whenCounted('permisos'),
            'usuarios_count' => $this->whenCounted('usuarios'),
            'permisos' => $this->whenLoaded('permisos', fn () => $this->permisos->pluck('codigo')->sort()->values()),
        ];
    }
}
