<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Espacio de direcciones independiente (RF-51): VLAN y subredes no chocan entre dominios.
 * Siempre hay uno por defecto, el de la institución.
 */
#[Fillable(['nombre', 'por_defecto'])]
class DominioDireccionamiento extends Model
{
    use Auditable;

    protected $table = 'dominios_direccionamiento';

    protected function casts(): array
    {
        return ['por_defecto' => 'boolean'];
    }

    public function vlans(): HasMany
    {
        return $this->hasMany(Vlan::class);
    }

    public function subredes(): HasMany
    {
        return $this->hasMany(Subred::class);
    }
}
