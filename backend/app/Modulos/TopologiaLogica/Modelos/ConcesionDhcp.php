<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** IP que un router entregó por DHCP a un equipo; se conserva mientras siga en su red. */
#[Fillable(['dispositivo_id', 'servidor_id', 'direccion'])]
class ConcesionDhcp extends Model
{
    use Auditable;

    protected $table = 'concesiones_dhcp';
}
