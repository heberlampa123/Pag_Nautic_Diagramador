<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dispositivo_id', 'red_inalambrica_id', 'interfaz_id', 'conectado_por'])]
class AsociacionInalambrica extends Model
{
    use Auditable;

    protected $table = 'asociaciones_inalambricas';

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class, 'dispositivo_id');
    }

    public function red(): BelongsTo
    {
        return $this->belongsTo(RedInalambrica::class, 'red_inalambrica_id');
    }

    public function interfaz(): BelongsTo
    {
        return $this->belongsTo(Interfaz::class);
    }
}
