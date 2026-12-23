<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Disposición guardada de un diagrama (físico o lógico) de un ambiente: posiciones de los
 * nodos y equipos agregados a mano. Es solo presentación: los datos están en las conexiones.
 */
class Diagrama extends Model
{
    protected $table = 'diagramas';

    protected $fillable = ['ambiente_id', 'tipo'];

    protected function casts(): array
    {
        return ['disposicion' => 'array', 'version_bloqueo' => 'integer'];
    }

    public function ambiente(): BelongsTo
    {
        return $this->belongsTo(Ambiente::class);
    }
}
