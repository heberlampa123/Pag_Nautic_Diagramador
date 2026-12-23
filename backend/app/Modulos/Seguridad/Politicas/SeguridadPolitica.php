<?php

namespace App\Modulos\Seguridad\Politicas;

use App\Modulos\Seguridad\Modelos\Usuario;

/**
 * Usuarios, roles, asignaciones y permisos excepcionales: solo con el permiso
 * seguridad.gestionar en toda la institución (Administrador del sistema, matriz 8.3).
 */
class SeguridadPolitica
{
    private function gestiona(Usuario $actor): bool
    {
        return $actor->tienePermisoEn('seguridad.gestionar');
    }

    public function viewAny(Usuario $actor): bool
    {
        return $this->gestiona($actor);
    }

    public function view(Usuario $actor): bool
    {
        return $this->gestiona($actor);
    }

    public function create(Usuario $actor): bool
    {
        return $this->gestiona($actor);
    }

    public function update(Usuario $actor): bool
    {
        return $this->gestiona($actor);
    }

    public function delete(Usuario $actor): bool
    {
        return $this->gestiona($actor);
    }
}
