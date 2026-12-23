<?php

namespace App\Modulos\Dispositivos\Recursos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class InterfazRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'medio' => $this->medio,
            'posicion' => $this->posicion,
            'tiene_caras' => $this->tiene_caras,
            'transceptor' => $this->transceptor,
            'admite_transceptor' => $this->admiteTransceptor(),
            'direccion_mac' => $this->direccion_mac === null ? null : Str::upper($this->direccion_mac),
            'admite_mac' => $this->admiteMac(),
            'habilitada' => $this->habilitada,
        ];
    }
}
