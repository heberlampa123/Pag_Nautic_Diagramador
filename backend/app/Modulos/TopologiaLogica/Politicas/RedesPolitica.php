<?php

namespace App\Modulos\TopologiaLogica\Politicas;

use App\Modulos\Seguridad\Modelos\Usuario;

/**
 * VLAN y subredes (RF-22, RF-52): las gestiona quien tiene direccionamiento.gestionar y las ve
 * también quien consulta. Son institucionales: sirven a todos los ambientes de su dominio.
 */
class RedesPolitica
{
    private const VEN = ['direccionamiento.gestionar', 'catalogo.gestionar', 'consultas.ver', 'consultas.institucion'];

    public function viewAny(Usuario $actor): bool
    {
        return collect(self::VEN)->contains(fn ($p) => $actor->tienePermiso($p));
    }

    public function create(Usuario $actor): bool
    {
        return $actor->tienePermiso('direccionamiento.gestionar');
    }

    public function update(Usuario $actor): bool
    {
        return $this->create($actor);
    }

    public function delete(Usuario $actor): bool
    {
        return $this->create($actor);
    }
}
