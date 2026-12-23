<?php

namespace App\Modulos\Seguridad\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rol de un usuario en un ámbito (RF-02, RN-13).
 */
#[Fillable(['usuario_id', 'rol_id', 'ambito_tipo', 'ambito_id'])]
class AsignacionRol extends Model
{
    use Auditable;

    protected $table = 'asignaciones_rol';

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }
}
