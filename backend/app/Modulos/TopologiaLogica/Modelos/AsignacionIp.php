<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dirección IPv4 de una interfaz (RF-39). Estática o reservada lleva dirección única en el dominio
 * (RN-08); dinámica no (RN-30). El dominio lo completa la base según la subred.
 */
#[Fillable(['interfaz_id', 'subred_id', 'direccion', 'modo'])]
class AsignacionIp extends Model
{
    use Auditable;

    public const MODOS = ['estatica' => 'Estática', 'reservada' => 'Reservada por DHCP', 'dinamica' => 'Dinámica'];

    protected $table = 'asignaciones_ip';

    public function interfaz(): BelongsTo
    {
        return $this->belongsTo(Interfaz::class);
    }

    public function subred(): BelongsTo
    {
        return $this->belongsTo(Subred::class);
    }
}
