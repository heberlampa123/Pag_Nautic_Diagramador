<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Categoría de dispositivos (RF-08): 4 iniciales, ampliables.
 */
#[Fillable(['nombre'])]
class CategoriaDispositivo extends Model
{
    use Auditable;

    protected $table = 'categorias_dispositivo';

    public function tipos(): HasMany
    {
        return $this->hasMany(TipoDispositivo::class);
    }
}
