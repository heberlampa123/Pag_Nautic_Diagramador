<?php

namespace App\Modulos\Catalogo\Recursos;

use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TipoRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'icono' => $this->icono,
            'es_pasivo' => $this->es_pasivo,
            'es_rack' => $this->es_rack,
            'prefijo_nombre' => $this->prefijo_nombre,
            'categoria' => ['id' => $this->categoria->id, 'nombre' => $this->categoria->nombre],
            'atributos_count' => $this->whenCounted('atributos'),
            'modelos_count' => $this->whenCounted('modelos'),
            'atributos' => $this->whenLoaded('atributos', fn () => $this->atributos->map(fn (DefinicionAtributo $a) => [
                'id' => $a->id,
                'clave' => $a->clave,
                'etiqueta' => $a->etiqueta,
                'tipo_dato' => $a->tipo_dato,
                'obligatorio' => $a->obligatorio,
                'opciones' => $a->opciones,
            ])),
        ];
    }
}
