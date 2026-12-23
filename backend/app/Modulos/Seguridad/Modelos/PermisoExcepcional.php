<?php

namespace App\Modulos\Seguridad\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permiso temporal otorgado por un administrador a otro usuario (RF-31, RN-14).
 * Dura como máximo 30 días, vence solo y puede revocarse antes.
 */
#[Fillable(['usuario_id', 'permiso_id', 'ambito_tipo', 'ambito_id', 'inicia_en', 'finaliza_en', 'motivo', 'otorgado_por'])]
class PermisoExcepcional extends Model
{
    use Auditable;

    public const MAX_DIAS = 30;

    protected $table = 'permisos_excepcionales';

    protected function casts(): array
    {
        return [
            'inicia_en' => 'datetime',
            'finaliza_en' => 'datetime',
            'revocado_en' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function permiso(): BelongsTo
    {
        return $this->belongsTo(Permiso::class);
    }

    public function otorgante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'otorgado_por');
    }

    public function revocador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revocado_por');
    }

    /** programado, vigente, vencido o revocado. */
    public function estado(): string
    {
        return match (true) {
            $this->revocado_en !== null => 'revocado',
            $this->finaliza_en->isPast() => 'vencido',
            $this->inicia_en->isFuture() => 'programado',
            default => 'vigente',
        };
    }

    /** Vigentes ahora: ya iniciados, sin vencer y sin revocar. */
    public function scopeVigentes(Builder $consulta): void
    {
        $consulta->whereNull('revocado_en')
            ->where('inicia_en', '<=', now())
            ->where('finaliza_en', '>', now());
    }

    public function scopeEnEstado(Builder $consulta, string $estado): void
    {
        match ($estado) {
            'vigente' => $consulta->vigentes(),
            'programado' => $consulta->whereNull('revocado_en')->where('inicia_en', '>', now()),
            'vencido' => $consulta->whereNull('revocado_en')->where('finaliza_en', '<=', now()),
            'revocado' => $consulta->whereNotNull('revocado_en'),
            default => null,
        };
    }
}
