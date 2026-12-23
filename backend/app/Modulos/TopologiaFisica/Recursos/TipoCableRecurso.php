<?php

namespace App\Modulos\TopologiaFisica\Recursos;

use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TipoCable */
class TipoCableRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'medio' => $this->medio,
            'categorias' => $this->whenLoaded('categorias', fn () => $this->categorias->map(fn ($c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'conexiones_count' => $c->conexiones_count ?? null,
            ])),
            'conexiones_count' => $this->whenCounted('conexiones'),
        ];
    }
}
