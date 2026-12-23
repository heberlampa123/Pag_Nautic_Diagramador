<?php

namespace App\Modulos\Infraestructura\Modelos;

use App\Compartido\Traits\Auditable;
use App\Compartido\Traits\DadoDeBaja;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['nombre', 'codigo'])]
class Edificio extends Model
{
    use Auditable, DadoDeBaja;

    public const NIVEL = 'edificio';

    protected $table = 'edificios';

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function padre(): BelongsTo
    {
        return $this->sede();
    }

    public function pisos(): HasMany
    {
        return $this->hasMany(Piso::class);
    }

    public function hijos(): HasMany
    {
        return $this->pisos();
    }

    public function ambientes(): HasManyThrough
    {
        return $this->hasManyThrough(Ambiente::class, Piso::class);
    }
}
