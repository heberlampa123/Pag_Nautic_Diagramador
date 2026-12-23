<?php

namespace App\Modulos\Seguridad\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'usuario' => $this->usuario,
            'correo' => $this->correo,
            'activo' => $this->activo,
            'debe_cambiar_password' => $this->debe_cambiar_password,
            'bloqueado' => (bool) $this->bloqueado_hasta?->isFuture(),
            'ultimo_acceso' => $this->ultimo_acceso?->toIso8601String(),
            'creado_en' => $this->created_at?->toIso8601String(),
            'asignaciones' => AsignacionRolRecurso::collection($this->whenLoaded('asignacionesRol')),
        ];
    }
}
