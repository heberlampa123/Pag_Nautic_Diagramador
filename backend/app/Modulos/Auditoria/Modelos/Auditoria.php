<?php

namespace App\Modulos\Auditoria\Modelos;

use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Registro inalterable de cambios e inicios de sesión (RNF-04).
 * Solo se inserta; la base de datos además ignora UPDATE y DELETE.
 */
class Auditoria extends Model
{
    public const UPDATED_AT = null;

    /** Lo que el trait Auditable guarda en lugar de una contraseña. */
    public const OCULTO = '(oculto)';

    protected $table = 'auditorias';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La auditoría no puede modificarse.'));
        static::deleting(fn () => throw new LogicException('La auditoría no puede eliminarse.'));
    }

    protected function casts(): array
    {
        return [
            'valores_anteriores' => 'array',
            'valores_nuevos' => 'array',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo(type: 'auditable_tipo', id: 'auditable_id');
    }
}
