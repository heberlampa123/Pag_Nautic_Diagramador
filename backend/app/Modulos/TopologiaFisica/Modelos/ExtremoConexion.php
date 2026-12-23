<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Extremo «a» o «b» de una conexión: la interfaz y, en elementos pasivos, la cara (RN-05).
 */
class ExtremoConexion extends Model
{
    protected $table = 'extremos_conexion';

    public $timestamps = false;

    protected $fillable = ['interfaz_id', 'cara', 'extremo', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function conexion(): BelongsTo
    {
        return $this->belongsTo(Conexion::class);
    }

    public function interfaz(): BelongsTo
    {
        return $this->belongsTo(Interfaz::class);
    }
}
