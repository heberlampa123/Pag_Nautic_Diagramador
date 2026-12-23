<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rango que entrega el DHCP en una subred y el servidor que lo entrega (RF-52). */
#[Fillable(['ip_inicio', 'ip_fin', 'servidor_dispositivo_id'])]
class RangoDhcp extends Model
{
    use Auditable;

    protected $table = 'rangos_dhcp';

    public function subred(): BelongsTo
    {
        return $this->belongsTo(Subred::class);
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class, 'servidor_dispositivo_id');
    }
}
