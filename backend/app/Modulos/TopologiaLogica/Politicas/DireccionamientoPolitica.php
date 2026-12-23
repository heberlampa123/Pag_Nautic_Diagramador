<?php

namespace App\Modulos\TopologiaLogica\Politicas;

use App\Modulos\Seguridad\Modelos\Usuario;

/**
 * Dominios de direccionamiento: los crea el Administrador para toda la institución (RF-51)
 * y los ve quien gestiona direccionamiento o consulta.
 */
class DireccionamientoPolitica
{
    private const VEN = ['direccionamiento.gestionar', 'catalogo.gestionar', 'consultas.ver', 'consultas.institucion'];

    public function viewAny(Usuario $actor): bool
    {
        return collect(self::VEN)->contains(fn ($p) => $actor->tienePermiso($p));
    }

    public function create(Usuario $actor): bool
    {
        return $actor->tienePermisoEn('catalogo.gestionar');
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
