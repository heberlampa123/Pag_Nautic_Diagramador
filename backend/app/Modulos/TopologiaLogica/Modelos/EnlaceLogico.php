<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Enlace del modo lógico entre dos interfaces, independiente del cableado físico (puede apuntar a él). */
#[Fillable(['interfaz_a_id', 'interfaz_b_id', 'tipo_cable_id', 'conexion_id', 'descripcion'])]
class EnlaceLogico extends Model
{
    use Auditable;

    protected $table = 'enlaces_logicos';

    public function interfazA(): BelongsTo
    {
        return $this->belongsTo(Interfaz::class, 'interfaz_a_id');
    }

    public function interfazB(): BelongsTo
    {
        return $this->belongsTo(Interfaz::class, 'interfaz_b_id');
    }

    public function tipoCable(): BelongsTo
    {
        return $this->belongsTo(TipoCable::class);
    }

    public function conexion(): BelongsTo
    {
        return $this->belongsTo(Conexion::class);
    }
}
