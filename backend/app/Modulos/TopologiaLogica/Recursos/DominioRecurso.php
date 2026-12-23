<?php

namespace App\Modulos\TopologiaLogica\Recursos;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DominioDireccionamiento */
class DominioRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'por_defecto' => $this->por_defecto,
            'vlans_count' => $this->whenCounted('vlans'),
            'subredes_count' => $this->whenCounted('subredes'),
        ];
    }
}
