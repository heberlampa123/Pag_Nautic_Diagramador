<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Red LAN del router, su servidor DHCP, su puerto WAN y si tiene salida a internet. */
#[Fillable(['interfaz_wan_id', 'ip_lan', 'prefijo_lan', 'dhcp_activo', 'dhcp_inicio', 'dhcp_fin', 'dns', 'salida_internet', 'red_ipv6'])]
class ConfiguracionRouter extends Model
{
    use Auditable;

    protected $table = 'configuraciones_router';

    protected function casts(): array
    {
        return ['prefijo_lan' => 'integer', 'dhcp_activo' => 'boolean', 'salida_internet' => 'boolean'];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class, 'dispositivo_id');
    }

    public function interfazWan(): BelongsTo
    {
        return $this->belongsTo(Interfaz::class, 'interfaz_wan_id');
    }
}
