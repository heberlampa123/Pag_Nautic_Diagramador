<?php

namespace App\Modulos\Dispositivos\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdjuntoRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre_original,
            'tipo_mime' => $this->tipo_mime,
            'tamano_bytes' => $this->tamano_bytes,
            'subido_en' => $this->created_at->toIso8601String(),
        ];
    }
}
