<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Atributo técnico de un tipo de dispositivo (RNF-01). La clave se genera al crearlo y no cambia:
 * con ella se guardan los valores en dispositivos.atributos.
 */
#[Fillable(['clave', 'etiqueta', 'tipo_dato', 'obligatorio', 'opciones', 'orden'])]
class DefinicionAtributo extends Model
{
    use Auditable;

    public const TIPOS_DATO = ['texto', 'numero', 'entero', 'booleano', 'fecha', 'lista'];

    protected $table = 'definiciones_atributo';

    protected function casts(): array
    {
        return ['obligatorio' => 'boolean', 'opciones' => 'array', 'orden' => 'integer'];
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoDispositivo::class, 'tipo_dispositivo_id');
    }
}
