<?php

namespace App\Modulos\Organizacion\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Carrera, dirección o unidad de la universidad (RF-42). Puede depender de otra.
 * No se elimina: se desactiva cuando deja de existir.
 */
#[Fillable(['padre_id', 'nombre', 'codigo'])]
class UnidadOrganizacional extends Model
{
    use Auditable;

    protected $table = 'unidades_organizacionales';

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'padre_id');
    }

    public function subunidades(): HasMany
    {
        return $this->hasMany(self::class, 'padre_id');
    }

    public function custodios(): HasMany
    {
        return $this->hasMany(Custodio::class);
    }

    public function ambientes(): HasMany
    {
        return $this->hasMany(Ambiente::class);
    }

    public function idsDescendientes(): array
    {
        $ids = [$this->id];
        for ($nivel = [$this->id]; $nivel; $ids = [...$ids, ...$nivel]) {
            $nivel = self::whereIn('padre_id', $nivel)->whereNotIn('id', $ids)->pluck('id')->all();
        }

        return $ids;
    }
}
