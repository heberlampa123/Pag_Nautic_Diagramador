<?php

namespace App\Modulos\Seguridad\Recursos;

use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermisoExcepcionalRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'estado' => $this->estado(),
            'usuario' => ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre, 'usuario' => $this->usuario->usuario],
            'permiso' => ['codigo' => $this->permiso->codigo, 'nombre' => $this->permiso->nombre],
            'ambito_tipo' => $this->ambito_tipo,
            'ambito_id' => $this->ambito_id,
            'ambito_nombre' => app(ServicioAmbitos::class)->nombre($this->ambito_tipo, $this->ambito_id),
            'inicia_en' => $this->inicia_en->toIso8601String(),
            'finaliza_en' => $this->finaliza_en->toIso8601String(),
            'motivo' => $this->motivo,
            'otorgado_por' => $this->otorgante->nombre,
            'revocado_en' => $this->revocado_en?->toIso8601String(),
            'revocado_por' => $this->revocador?->nombre,
            'motivo_revocacion' => $this->motivo_revocacion,
        ];
    }
}
