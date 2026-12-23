<?php

namespace App\Modulos\Infraestructura\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Oficina, sala de servidores, cuarto de telecomunicaciones, laboratorio, etc. (RF-06).
 */
#[Fillable(['nombre', 'es_tecnico'])]
class TipoAmbiente extends Model
{
    use Auditable;

    /** Tipo del ambiente que el sistema crea en cada piso; no se elige a mano. */
    public const AREAS_COMUNES = 'Áreas comunes';

    protected $table = 'tipos_ambiente';

    protected function casts(): array
    {
        return ['es_tecnico' => 'boolean'];
    }
}
