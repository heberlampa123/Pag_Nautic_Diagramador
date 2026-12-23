<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de una marca con los puertos que trae de fábrica (RF-09).
 * Si lo crea un técnico desde el registro queda por revisar, y se puede usar de inmediato (RF-50, RN-49).
 */
#[Fillable(['tipo_dispositivo_id', 'fabricante_id', 'nombre', 'unidades_rack', 'estado_revision', 'creado_por'])]
class ModeloDispositivo extends Model
{
    use Auditable;

    public const APROBADO = 'aprobado';

    public const POR_REVISAR = 'por_revisar';

    protected $table = 'modelos_dispositivo';

    protected function casts(): array
    {
        return ['unidades_rack' => 'integer'];
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoDispositivo::class, 'tipo_dispositivo_id');
    }

    public function fabricante(): BelongsTo
    {
        return $this->belongsTo(Fabricante::class);
    }

    public function dispositivos(): HasMany
    {
        return $this->hasMany(Dispositivo::class, 'modelo_dispositivo_id');
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }

    public function estaPorRevisar(): bool
    {
        return $this->estado_revision === self::POR_REVISAR;
    }

    public function puertos(): HasMany
    {
        return $this->hasMany(PlantillaPuerto::class)->orderBy('posicion');
    }
}
