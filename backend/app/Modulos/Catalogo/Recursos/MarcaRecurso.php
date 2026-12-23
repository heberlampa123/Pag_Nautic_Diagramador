<?php

namespace App\Modulos\Catalogo\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarcaRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'modelos_count' => $this->whenCounted('modelos'),
        ];
    }
}
