<?php

namespace App\Modulos\Organizacion\Politicas;

use App\Modulos\Seguridad\Modelos\Usuario;

/**
 * Unidades y custodios: se gestionan con organizacion.gestionar en toda la institución
 * (Administrador del sistema, matriz 8.3).
 *  - Las unidades (sin datos personales) también las ve quien consulta o registra ambientes.
 *  - Los custodios son datos personales: solo quien los gestiona o asigna a dispositivos (RNF de privacidad).
 */
class OrganizacionPolitica
{
    /** Basta con uno de estos permisos para ver la lista. */
    protected const VEN = ['organizacion.gestionar', 'infraestructura.gestionar', 'consultas.ver', 'consultas.institucion'];

    public function viewAny(Usuario $actor): bool
    {
        return collect(static::VEN)->contains(fn ($p) => $actor->tienePermiso($p));
    }

    public function gestionar(Usuario $actor): bool
    {
        return $actor->tienePermisoEn('organizacion.gestionar');
    }

    public function create(Usuario $actor): bool
    {
        return $this->gestionar($actor);
    }

    public function update(Usuario $actor): bool
    {
        return $this->gestionar($actor);
    }
}
