<?php

namespace App\Modulos\Infraestructura\Modelos;

use App\Compartido\Traits\Auditable;
use App\Compartido\Traits\DadoDeBaja;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nombre', 'nivel'])]
class Piso extends Model
{
    use Auditable, DadoDeBaja;

    public const NIVEL = 'piso';

    protected $table = 'pisos';

    protected array $auditoriaExcluir = ['plano_version', 'plano_dibujo'];

    protected function casts(): array
    {
        return ['nivel' => 'integer', 'plano_version' => 'integer', 'plano_dibujo' => 'array', 'plano_dibujo_version' => 'integer'];
    }

    public function edificio(): BelongsTo
    {
        return $this->belongsTo(Edificio::class);
    }

    public function padre(): BelongsTo
    {
        return $this->edificio();
    }

    public function ambientes(): HasMany
    {
        return $this->hasMany(Ambiente::class);
    }

    /** Los ambientes registrados por el usuario (sin el área común del sistema). */
    public function hijos(): HasMany
    {
        return $this->ambientes()->where('es_area_comun', false);
    }
}
