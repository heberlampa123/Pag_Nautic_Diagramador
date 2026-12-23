<?php

namespace App\Modulos\Seguridad\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conjunto de permisos con nombre (4 predefinidos, RF-33).
 */
#[Fillable(['nombre', 'descripcion', 'es_sistema'])]
class Rol extends Model
{
    use Auditable;

    protected $table = 'roles';

    protected function casts(): array
    {
        return ['es_sistema' => 'boolean'];
    }

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permiso', 'rol_id', 'permiso_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionRol::class);
    }
}
