<?php

namespace App\Modulos\Seguridad\Recursos;

use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AsignacionRolRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rol_id' => $this->rol_id,
            'rol' => $this->rol->nombre,
            'ambito_tipo' => $this->ambito_tipo,
            'ambito_id' => $this->ambito_id,
            'ambito_nombre' => app(ServicioAmbitos::class)->nombre($this->ambito_tipo, $this->ambito_id),
        ];
    }
}
