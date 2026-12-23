<?php

namespace App\Modulos\Dispositivos\Modelos;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acontecimiento del ciclo de vida de un dispositivo (RF-14 a RF-17).
 */
#[Fillable([
    'tipo_evento', 'ambiente_origen_id', 'ambiente_destino_id', 'estado_anterior', 'estado_nuevo',
    'custodio_anterior_id', 'custodio_nuevo_id', 'motivo', 'datos', 'realizado_por', 'ocurrido_en',
])]
class EventoDispositivo extends Model
{
    protected $table = 'eventos_dispositivo';

    protected function casts(): array
    {
        return ['datos' => 'array', 'ocurrido_en' => 'datetime'];
    }

    public function ambienteOrigen(): BelongsTo
    {
        return $this->belongsTo(Ambiente::class, 'ambiente_origen_id');
    }

    public function ambienteDestino(): BelongsTo
    {
        return $this->belongsTo(Ambiente::class, 'ambiente_destino_id');
    }

    public function custodioAnterior(): BelongsTo
    {
        return $this->belongsTo(Custodio::class, 'custodio_anterior_id');
    }

    public function custodioNuevo(): BelongsTo
    {
        return $this->belongsTo(Custodio::class, 'custodio_nuevo_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'realizado_por');
    }

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class);
    }
}
