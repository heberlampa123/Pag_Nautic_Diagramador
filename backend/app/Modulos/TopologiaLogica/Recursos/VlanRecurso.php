<?php

namespace App\Modulos\TopologiaLogica\Recursos;

use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vlan */
class VlanRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'nombre' => $this->nombre,
            'color' => $this->color,
            'dominio' => $this->whenLoaded('dominio', fn () => ['id' => $this->dominio->id, 'nombre' => $this->dominio->nombre]),
            'subredes_count' => $this->whenCounted('subredes'),
            'redes_count' => $this->whenCounted('redesRouter'),
            'wifi_count' => $this->whenCounted('redesWifi'),
            'nativa_count' => $this->whenCounted('puertosNativa'),
            'puertos_count' => $this->when(
                isset($this->puertos_acceso_count),
                fn () => $this->puertos_acceso_count + $this->puertos_troncales_count,
            ),
        ];
    }
}
