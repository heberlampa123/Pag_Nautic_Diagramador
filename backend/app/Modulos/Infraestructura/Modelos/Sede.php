<?php

namespace App\Modulos\Infraestructura\Modelos;

use App\Compartido\Traits\Auditable;
use App\Compartido\Traits\DadoDeBaja;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nombre', 'codigo', 'direccion'])]
class Sede extends Model
{
    use Auditable, DadoDeBaja;

    public const NIVEL = 'sede';

    protected $table = 'sedes';

    public function edificios(): HasMany
    {
        return $this->hasMany(Edificio::class);
    }

    public function hijos(): HasMany
    {
        return $this->edificios();
    }
}
