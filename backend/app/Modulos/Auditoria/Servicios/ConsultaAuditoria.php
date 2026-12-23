<?php

namespace App\Modulos\Auditoria\Servicios;

use App\Compartido\Fechas;
use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Qué registros ve cada usuario (RF-41, RNF-04): con auditoria.ver en la institución, todos; en un ámbito, los de sus lugares
 * y los de sus equipos, puertos y cables. Los de usuarios y custodios son datos personales: solo para quien los gestiona.
 */
class ConsultaAuditoria
{
    /** Tipos cuya tabla tiene dispositivo_id. */
    private const DEL_EQUIPO = [
        'interfaz' => 'interfaces', 'mantenimiento' => 'mantenimientos', 'red_inalambrica' => 'redes_inalambricas',
        'asociacion_inalambrica' => 'asociaciones_inalambricas', 'configuracion_router' => 'configuraciones_router',
        'red_vlan' => 'redes_vlan', 'concesion_dhcp' => 'concesiones_dhcp',
    ];

    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    public function veTodo(Usuario $usuario): bool
    {
        return $usuario->tienePermisoEn('auditoria.ver');
    }

    public function visibles(Usuario $usuario): Builder
    {
        $consulta = Auditoria::query();
        if (! $this->veTodo($usuario)) {
            return $consulta->where(function ($q) use ($usuario) {
                foreach (['sede', 'edificio', 'piso', 'ambiente'] as $nivel) {
                    $q->orWhere(fn ($q) => $q->where('auditable_tipo', $nivel)
                        ->whereIn('auditable_id', $this->acceso->idsDentro($usuario, 'auditoria.ver', $nivel)));
                }
                $this->deEquipos($q, Dispositivo::whereIn('ambiente_id', $this->acceso->idsDentro($usuario, 'auditoria.ver', Ambiente::NIVEL))->select('id'));
            });
        }
        $reservados = [
            ...($usuario->tienePermiso('seguridad.gestionar') ? [] : $this->tiposDe('seguridad')),
            ...($usuario->can('viewAny', Custodio::class) ? [] : ['custodio']),
        ];

        return $consulta->when($reservados, fn ($q) => $q->where(fn ($q) => $q->whereNotIn('auditable_tipo', $reservados)
            ->orWhereIn('evento', ['exportacion', 'importacion'])));
    }

    /** @param  array{grupo?: ?string, buscar?: ?string, usuario_id?: ?int, evento?: ?string, modulo?: ?string, desde?: ?string, hasta?: ?string}  $f */
    public function filtrar(Usuario $usuario, array $f): Builder
    {
        $consulta = self::deGrupo($this->visibles($usuario), $f['grupo'] ?? null)
            ->when($f['usuario_id'] ?? null, fn ($q, $id) => $q->where('usuario_id', $id))
            ->when($f['evento'] ?? null, fn ($q, $evento) => $q->where('evento', $evento))
            ->when($f['modulo'] ?? null, fn ($q, $modulo) => $q->whereIn('auditable_tipo', $this->guardados($this->tiposDe($modulo))))
            ->when(trim($f['buscar'] ?? ''), fn ($q, $texto) => $q->where(function ($q) use ($texto) {
                $q->whereHas('usuario', fn ($u) => $u->whereLike('nombre', "%{$texto}%"));
                foreach (['nombre', 'nombre_original', 'reporte', 'ssid'] as $campo) {
                    $q->orWhereLike("valores_nuevos->{$campo}", "%{$texto}%")->orWhereLike("valores_anteriores->{$campo}", "%{$texto}%");
                }
                // El equipo y todo lo suyo: sus puertos, cables, red y archivos.
                $this->deEquipos($q, Dispositivo::where(fn ($d) => $d->whereLike('nombre', "%{$texto}%")
                    ->orWhereLike('codigo_interno', "%{$texto}%")->orWhereLike('codigo_patrimonial', "%{$texto}%"))->select('id'));
            }));

        return Fechas::entre($consulta, 'created_at', $f['desde'] ?? null, $f['hasta'] ?? null);
    }

    /** Cambios, o accesos y exportaciones; sin elegir, todo. */
    public static function deGrupo(Builder $consulta, ?string $grupo): Builder
    {
        return $consulta->when($grupo, fn ($q) => $q->whereIn('evento', CatalogoAuditoria::ACCESOS, not: $grupo === 'cambios'));
    }

    /** @return list<string> */
    private function tiposDe(string $modulo): array
    {
        return array_keys(array_filter(CatalogoAuditoria::TIPOS, fn (array $t) => $t[1] === $modulo));
    }

    /**
     * Con la clase completa, que es lo que guardaron los registros antiguos.
     *
     * @param  list<string>  $tipos
     * @return list<string>
     */
    private function guardados(array $tipos): array
    {
        return [...$tipos, ...array_values(array_intersect_key(Relation::morphMap(), array_flip($tipos)))];
    }

    /** Agrega los registros de esos equipos y de lo que les pertenece, también lo ya eliminado. */
    private function deEquipos(Builder $q, Builder $equipos): void
    {
        $de = fn (string $tipo, $ids) => fn ($q) => $q->whereIn('auditable_tipo', $this->guardados([$tipo]))->whereIn('auditable_id', $ids);
        $puertos = DB::table('interfaces')->whereIn('dispositivo_id', $equipos)->select('id');

        $q->orWhere($de('dispositivo', $equipos));
        foreach (self::DEL_EQUIPO as $tipo => $tabla) {
            $q->orWhere($de($tipo, DB::table($tabla)->whereIn('dispositivo_id', $equipos)->select('id')));
        }
        $q->orWhere($de('conexion', DB::table('extremos_conexion')->whereIn('interfaz_id', $puertos)->select('conexion_id')))
            ->orWhere($de('enlace_logico', DB::table('enlaces_logicos')->where(fn ($e) => $e->whereIn('interfaz_a_id', $puertos)->orWhereIn('interfaz_b_id', $puertos))->select('id')))
            ->orWhere($de('asignacion_ip', DB::table('asignaciones_ip')->whereIn('interfaz_id', $puertos)->select('id')));
        foreach (['valores_nuevos', 'valores_anteriores'] as $valores) {
            $q->orWhereIn(DB::raw("({$valores}->>'dispositivo_id')::bigint"), $equipos)
                ->orWhere(fn ($q) => $q->where("{$valores}->adjuntable_tipo", 'dispositivo')->whereIn(DB::raw("({$valores}->>'adjuntable_id')::bigint"), $equipos));
        }
    }
}
