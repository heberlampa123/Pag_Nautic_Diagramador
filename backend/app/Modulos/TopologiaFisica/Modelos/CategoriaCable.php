<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Categoría de un tipo de cable: Cat6, OM3, OS2… (RF-55).
 */
#[Fillable(['nombre'])]
class CategoriaCable extends Model
{
    use Auditable;

    protected $table = 'categorias_cable';

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoCable::class, 'tipo_cable_id');
    }

    public function conexiones(): HasMany
    {
        return $this->hasMany(Conexion::class);
    }
}
