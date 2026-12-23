<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tipo de cable del catálogo: UTP, STP, fibra, consola… (RF-55).
 * Su medio define qué puertos puede unir (RN-06, RN-44).
 */
#[Fillable(['nombre', 'medio'])]
class TipoCable extends Model
{
    use Auditable;

    public const MEDIOS = ['cobre' => 'Cobre', 'fibra' => 'Fibra', 'consola' => 'Consola'];

    protected $table = 'tipos_cable';

    public function categorias(): HasMany
    {
        return $this->hasMany(CategoriaCable::class)->orderBy('nombre');
    }

    public function conexiones(): HasMany
    {
        return $this->hasMany(Conexion::class);
    }
}
