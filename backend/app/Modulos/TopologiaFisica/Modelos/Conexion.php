<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cable entre dos interfaces (RF-18). Vigente mientras no tenga fecha de fin (RN-31).
 */
class Conexion extends Model
{
    use Auditable;

    public const TRAMOS = ['horizontal' => 'Horizontal', 'troncal' => 'Troncal', 'parcheo' => 'Parcheo'];

    protected $table = 'conexiones';

    protected $fillable = ['tipo_cable_id', 'categoria_cable_id', 'tramo', 'etiqueta', 'longitud_m', 'es_cruzado', 'color'];

    protected function casts(): array
    {
        return ['inicio_en' => 'datetime', 'fin_en' => 'datetime', 'longitud_m' => 'decimal:2', 'es_cruzado' => 'boolean'];
    }

    /** Con categorias_exists: así estaIncompleta() no consulta una vez por cable. */
    public function tipoCable(): BelongsTo
    {
        return $this->belongsTo(TipoCable::class)->withExists('categorias');
    }

    public function categoriaCable(): BelongsTo
    {
        return $this->belongsTo(CategoriaCable::class);
    }

    public function extremos(): HasMany
    {
        return $this->hasMany(ExtremoConexion::class)->orderBy('extremo');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }

    public function scopeVigentes(Builder $consulta): Builder
    {
        return $consulta->whereNull('fin_en');
    }

    public function scopeDelDispositivo(Builder $consulta, int $dispositivoId): Builder
    {
        return $consulta->whereHas('extremos.interfaz', fn ($q) => $q->where('dispositivo_id', $dispositivoId));
    }

    public function estaVigente(): bool
    {
        return $this->fin_en === null;
    }

    /** Faltan datos del cable: se completan después (CU-09, 7a). */
    public function estaIncompleta(): bool
    {
        $conCategorias = $this->tipoCable?->categorias_exists ?? $this->tipoCable?->categorias()->exists();

        return $this->categoria_cable_id === null && $conCategorias
            || $this->tramo === null || $this->etiqueta === null || $this->longitud_m === null;
    }
}
