<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Subred IPv4 (CIDR) de un dominio, con su VLAN y puerta de enlace (RF-22, RN-09, RN-35). */
#[Fillable(['dominio_direccionamiento_id', 'vlan_id', 'red', 'puerta_enlace', 'descripcion'])]
class Subred extends Model
{
    use Auditable;

    protected $table = 'subredes';

    public function dominio(): BelongsTo
    {
        return $this->belongsTo(DominioDireccionamiento::class, 'dominio_direccionamiento_id');
    }

    public function vlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class);
    }

    public function rangos(): HasMany
    {
        return $this->hasMany(RangoDhcp::class)->orderBy('ip_inicio');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionIp::class);
    }

    /** IP apartadas para equipos que todavía no están. */
    public function reservas(): HasMany
    {
        return $this->asignaciones()->reservas()->orderBy('direccion');
    }
}
