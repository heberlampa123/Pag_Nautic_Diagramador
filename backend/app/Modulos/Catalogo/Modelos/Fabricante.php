<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Marca de dispositivos (RF-09).
 */
#[Fillable(['nombre'])]
class Fabricante extends Model
{
    use Auditable;

    protected $table = 'fabricantes';

    public function modelos(): HasMany
    {
        return $this->hasMany(ModeloDispositivo::class);
    }
}
