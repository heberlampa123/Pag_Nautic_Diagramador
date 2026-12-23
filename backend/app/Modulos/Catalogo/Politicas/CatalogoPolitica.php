<?php

namespace App\Modulos\Catalogo\Politicas;

use App\Modulos\Seguridad\Modelos\Usuario;

/**
 * Catálogos: los gestiona el Administrador en toda la institución (matriz 8.3)
 * y los ve quien consulta o registra dispositivos.
 */
class CatalogoPolitica
{
    /** Basta con uno de estos permisos para ver el catálogo. */
    protected const VEN = [
        'catalogo.gestionar', 'modelos.crear', 'modelos.validar', 'dispositivos.gestionar',
        'importacion.ejecutar', 'conexiones.gestionar', 'consultas.ver', 'consultas.institucion',
    ];

    public function viewAny(Usuario $actor): bool
    {
        return collect(self::VEN)->contains(fn ($p) => $actor->tienePermiso($p));
    }

    public function view(Usuario $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function gestionar(Usuario $actor): bool
    {
        return $actor->tienePermisoEn('catalogo.gestionar');
    }

    /** Un técnico crea modelos desde el registro: quedan por revisar (RF-50). */
    public function crearPorRevisar(Usuario $actor): bool
    {
        return $actor->tienePermiso('modelos.crear');
    }

    /** Aprobar, corregir o fusionar los modelos por revisar. */
    public function validar(Usuario $actor): bool
    {
        return $actor->tienePermisoEn('modelos.validar');
    }

    public function create(Usuario $actor): bool
    {
        return $this->gestionar($actor);
    }

    public function update(Usuario $actor): bool
    {
        return $this->gestionar($actor);
    }

    public function delete(Usuario $actor): bool
    {
        return $this->gestionar($actor);
    }
}
