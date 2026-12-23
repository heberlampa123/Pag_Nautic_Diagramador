<?php

namespace App\Modulos\Seguridad\Servicios;

use App\Modulos\Seguridad\Modelos\AsignacionRol;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Modelos\Usuario;

/**
 * Permisos efectivos de un usuario: los de sus roles más los excepcionales
 * vigentes (RF-32), cada uno con el ámbito donde se aplica.
 */
class ServicioPermisos
{
    public function __construct(private ServicioAmbitos $ambitos) {}

    /** @return list<string> códigos de permiso ordenados, sin importar el ámbito */
    public function codigosEfectivos(Usuario $usuario): array
    {
        return Permiso::query()
            ->where(fn ($q) => $q
                ->whereHas('roles', fn ($r) => $r->whereIn(
                    'roles.id',
                    $usuario->asignacionesRol()->select('rol_id'),
                ))
                ->orWhereIn('id', $usuario->permisosExcepcionales()->vigentes()->select('permiso_id')))
            ->orderBy('codigo')
            ->pluck('codigo')
            ->all();
    }

    /**
     * Ámbitos donde el usuario tiene el permiso.
     *
     * @return list<array{0: string, 1: int|null}>
     */
    public function ambitosCon(Usuario $usuario, string $codigo): array
    {
        $porRol = AsignacionRol::where('usuario_id', $usuario->id)
            ->whereHas('rol.permisos', fn ($q) => $q->where('codigo', $codigo))
            ->get(['ambito_tipo', 'ambito_id']);
        $excepcionales = PermisoExcepcional::where('usuario_id', $usuario->id)->vigentes()
            ->whereHas('permiso', fn ($q) => $q->where('codigo', $codigo))
            ->get(['ambito_tipo', 'ambito_id']);

        return $porRol->concat($excepcionales)
            ->map(fn ($a) => [$a->ambito_tipo, $a->ambito_id === null ? null : (int) $a->ambito_id])
            ->unique(fn ($a) => "{$a[0]}:{$a[1]}")
            ->values()
            ->all();
    }

    public function puedeEn(array $ambitosDelUsuario, string $tipo, ?int $id): bool
    {
        foreach ($this->ambitos->ancestros($tipo, $id) as [$t, $i]) {
            foreach ($ambitosDelUsuario as [$ta, $ia]) {
                if ($ta === $t && $ia === $i) {
                    return true;
                }
            }
        }

        return false;
    }
}
