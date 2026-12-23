<?php

namespace App\Modulos\Organizacion\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Funcionario a cargo de dispositivos (RN-38). Si se desvincula se marca inactivo
 * y conserva su historial.
 */
#[Fillable(['unidad_organizacional_id', 'nombre_completo', 'cargo'])]
class Custodio extends Model
{
    use Auditable;

    protected $table = 'custodios';

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_organizacional_id');
    }

    /** Equipos a su cargo; los dados de baja ya no cuentan. */
    public function equipos(): HasMany
    {
        return $this->hasMany(Dispositivo::class)->where('estado', '!=', 'dado_de_baja');
    }
}
