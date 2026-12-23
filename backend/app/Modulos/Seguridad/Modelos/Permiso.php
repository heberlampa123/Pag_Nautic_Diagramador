<?php

namespace App\Modulos\Seguridad\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Operación que puede autorizarse (catálogo fijo del sistema).
 */
#[Fillable(['codigo', 'nombre', 'modulo'])]
class Permiso extends Model
{
    use Auditable;

    protected $table = 'permisos';

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_permiso', 'permiso_id', 'rol_id');
    }
}
