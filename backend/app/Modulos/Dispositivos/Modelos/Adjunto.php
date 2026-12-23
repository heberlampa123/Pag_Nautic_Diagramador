<?php

namespace App\Modulos\Dispositivos\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Imagen o PDF de hasta 5 MB de un dispositivo o de un mantenimiento (RF-49). Se guarda en el disco privado.
 */
class Adjunto extends Model
{
    use Auditable;

    public const MAXIMO = 5;

    public const TAMANO_KB = 5120;

    protected $table = 'adjuntos';

    protected function casts(): array
    {
        return ['tamano_bytes' => 'integer'];
    }

    public function adjuntable(): MorphTo
    {
        return $this->morphTo('adjuntable', 'adjuntable_tipo', 'adjuntable_id');
    }

    /** Dispositivo del que depende su acceso. */
    public function dispositivo(): Dispositivo
    {
        $dueno = $this->adjuntable;

        return $dueno instanceof Mantenimiento ? $dueno->dispositivo : $dueno;
    }
}
