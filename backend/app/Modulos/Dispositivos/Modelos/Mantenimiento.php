<?php

namespace App\Modulos\Dispositivos\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Mantenimiento preventivo o correctivo, hecho por la UTIC o por un proveedor (RF-15).
 */
#[Fillable(['tipo', 'tipo_ejecutor', 'proveedor', 'fecha_inicio', 'fecha_fin', 'descripcion', 'resultado'])]
class Mantenimiento extends Model
{
    use Auditable;

    protected $table = 'mantenimientos';

    protected function casts(): array
    {
        return ['fecha_inicio' => 'date:Y-m-d', 'fecha_fin' => 'date:Y-m-d'];
    }

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function adjuntos(): MorphMany
    {
        return $this->morphMany(Adjunto::class, 'adjuntable', 'adjuntable_tipo', 'adjuntable_id')->orderBy('id');
    }
}
