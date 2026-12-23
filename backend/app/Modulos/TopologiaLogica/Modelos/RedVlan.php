<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Red de una VLAN en un router: su puerta de enlace y su DHCP. Mismos campos que la red local del router. */
#[Fillable(['dispositivo_id', 'vlan_id', 'ip_lan', 'prefijo_lan', 'dhcp_activo', 'dhcp_inicio', 'dhcp_fin', 'dns'])]
class RedVlan extends Model
{
    use Auditable;

    protected $table = 'redes_vlan';

    protected function casts(): array
    {
        return ['prefijo_lan' => 'integer', 'dhcp_activo' => 'boolean'];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class, 'dispositivo_id');
    }

    public function vlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class);
    }
}
