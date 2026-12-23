<?php

namespace App\Modulos\Seguridad\Recursos;

use App\Modulos\Seguridad\Servicios\ServicioPermisos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos del usuario con sesión iniciada, con sus roles y permisos
 * efectivos para armar el menú de la SPA.
 */
class UsuarioActualRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'usuario' => $this->usuario,
            'correo' => $this->correo,
            'debe_cambiar_password' => $this->debe_cambiar_password,
            'ultimo_acceso' => $this->ultimo_acceso?->toIso8601String(),
            'roles' => $this->asignacionesRol()->with('rol:id,nombre')->get()->map(fn ($a) => [
                'rol' => $a->rol->nombre,
                'ambito_tipo' => $a->ambito_tipo,
                'ambito_id' => $a->ambito_id,
            ]),
            'permisos' => app(ServicioPermisos::class)->codigosEfectivos($this->resource),
        ];
    }
}
