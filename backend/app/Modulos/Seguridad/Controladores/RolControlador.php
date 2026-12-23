<?php

namespace App\Modulos\Seguridad\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Recursos\RolRecurso;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use App\Modulos\Seguridad\Servicios\ServicioRoles;
use App\Modulos\Seguridad\Solicitudes\GuardarRolSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Roles y sus permisos (RF-33), catálogo de permisos y opciones de ámbito.
 */
class RolControlador extends Controller
{
    public function __construct(private ServicioRoles $servicio) {}

    /** Personas con el rol: quien lo tiene en dos ámbitos cuenta una vez. */
    private static function usuarios(): array
    {
        return ['asignaciones as usuarios_count' => fn ($q) => $q->select(DB::raw('count(distinct usuario_id)'))];
    }

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Rol::class);

        return RolRecurso::collection(Rol::withCount(['permisos', ...self::usuarios()])->orderByDesc('es_sistema')->orderBy('nombre')->get());
    }

    public function store(GuardarRolSolicitud $solicitud): JsonResponse
    {
        Gate::authorize('create', Rol::class);
        $rol = $this->servicio->crear($solicitud->safe()->only(['nombre', 'descripcion']), $solicitud->validated('permisos'));

        return (new RolRecurso($rol->load('permisos')))->response()->setStatusCode(201);
    }

    public function show(Rol $rol): RolRecurso
    {
        Gate::authorize('view', $rol);

        return new RolRecurso($rol->load('permisos')->loadCount(self::usuarios()));
    }

    public function update(GuardarRolSolicitud $solicitud, Rol $rol): RolRecurso
    {
        Gate::authorize('update', $rol);
        $this->servicio->actualizar($rol, $solicitud->safe()->only(['nombre', 'descripcion']), $solicitud->validated('permisos'));

        return new RolRecurso($rol->load('permisos')->loadCount(self::usuarios()));
    }

    public function destroy(Rol $rol): Response
    {
        Gate::authorize('delete', $rol);
        $this->servicio->eliminar($rol);

        return response()->noContent();
    }

    public function permisos(): JsonResponse
    {
        Gate::authorize('viewAny', Rol::class);

        return response()->json(['data' => Permiso::orderBy('modulo')->orderBy('id')->get(['codigo', 'nombre', 'modulo'])]);
    }

    /** Opciones para asignar un rol en un ámbito (?tipo=sede|edificio|piso|ambiente). */
    public function ambitos(Request $request, ServicioAmbitos $ambitos): JsonResponse
    {
        Gate::authorize('viewAny', Usuario::class);
        $tipo = $request->validate(['tipo' => ['required', Rule::in(array_keys(ServicioAmbitos::TABLAS))]])['tipo'];

        return response()->json(['data' => $ambitos->opciones($tipo)]);
    }
}
