<?php

namespace App\Modulos\Infraestructura\Servicios;

use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quién ve y quién gestiona cada lugar (matriz 8.3):
 *  - Ver: consultas.institucion ve todo; con consultas.ver se ve el ámbito, lo que contiene
 *    y los lugares superiores necesarios para navegar hasta él.
 *  - Gestionar: infraestructura.gestionar en un ámbito que contenga el lugar.
 */
class ServicioAccesoInfraestructura
{
    public function __construct(private ServicioAmbitos $ambitos) {}

    public function veTodo(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('consultas.institucion') || $usuario->tienePermisoEn('consultas.ver');
    }

    public function puedeVer(Usuario $usuario, string $nivel, int $id): bool
    {
        if ($this->veTodo($usuario)) {
            return true;
        }

        return in_array($id, $this->idsVisibles($usuario, $nivel), true);
    }

    /** Limita una consulta del nivel dado a lo que el usuario puede ver. */
    public function filtrarVisibles(Builder $consulta, Usuario $usuario, string $nivel): Builder
    {
        return $this->veTodo($usuario) ? $consulta : $consulta->whereIn($consulta->qualifyColumn('id'), $this->idsVisibles($usuario, $nivel));
    }

    public function puedeGestionar(Usuario $usuario, string $nivel = 'institucion', ?int $id = null): bool
    {
        return $usuario->tienePermisoEn('infraestructura.gestionar', $nivel, $id);
    }

    /** @return list<int> */
    private function idsVisibles(Usuario $usuario, string $nivel): array
    {
        return $this->idsDentro($usuario, 'consultas.ver', $nivel, conSuperiores: true);
    }

    /**
     * Lugares de un nivel dentro de los ámbitos donde tiene el permiso y, si se pide, los que los contienen.
     *
     * @return list<int>
     */
    public function idsDentro(Usuario $usuario, string $permiso, string $nivel, bool $conSuperiores = false): array
    {
        $orden = array_flip(ServicioAmbitos::TIPOS);
        $ids = [];
        foreach ($usuario->ambitosCon($permiso) as [$tipo, $id]) {
            if ($id !== null && ($conSuperiores || $orden[$nivel] >= $orden[$tipo])) {
                array_push($ids, ...$this->ambitos->idsRelacionados($nivel, $tipo, $id));
            }
        }

        return array_values(array_unique($ids));
    }
}
