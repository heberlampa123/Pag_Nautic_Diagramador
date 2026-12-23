<?php

namespace App\Modulos\Infraestructura\Politicas;

use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Sedes, edificios, pisos y ambientes: se ven según consultas.* y se gestionan
 * con infraestructura.gestionar en un ámbito que contenga el lugar.
 */
class InfraestructuraPolitica
{
    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    public function viewAny(Usuario $actor): bool
    {
        return $actor->tienePermiso('consultas.ver') || $actor->tienePermiso('consultas.institucion');
    }

    public function view(Usuario $actor, Model $lugar): bool
    {
        return $this->acceso->puedeVer($actor, $lugar::NIVEL, $lugar->id);
    }

    /** Crear dentro de $padre (sin padre: una sede, que requiere toda la institución). */
    public function create(Usuario $actor, ?Model $padre = null): bool
    {
        return $padre
            ? $this->acceso->puedeGestionar($actor, $padre::NIVEL, $padre->id)
            : $this->acceso->puedeGestionar($actor);
    }

    public function update(Usuario $actor, Model $lugar): bool
    {
        return $this->acceso->puedeGestionar($actor, $lugar::NIVEL, $lugar->id);
    }

    /** Acomodar el plano de un piso vigente (RF-34): permiso de planos en su ámbito. */
    public function editarPlano(Usuario $actor, Piso $piso): bool
    {
        return $piso->dado_de_baja_en === null && $actor->tienePermisoEn('planos.gestionar', Piso::NIVEL, $piso->id);
    }
}
