<?php

namespace App\Modulos\Seguridad\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Recursos\PermisoExcepcionalRecurso;
use App\Modulos\Seguridad\Servicios\ServicioPermisosExcepcionales;
use App\Modulos\Seguridad\Solicitudes\OtorgarPermisoExcepcionalSolicitud;
use App\Modulos\Seguridad\Solicitudes\RevocarPermisoExcepcionalSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Permisos excepcionales (RF-31): listado, otorgamiento y revocación.
 */
class PermisoExcepcionalControlador extends Controller
{
    private const RELACIONES = ['usuario', 'permiso', 'otorgante', 'revocador'];

    public function __construct(private ServicioPermisosExcepcionales $servicio) {}

    /** Filtros: buscar (usuario o permiso), estado (vigente|programado|vencido|revocado), usuario_id. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PermisoExcepcional::class);

        $permisos = PermisoExcepcional::query()
            ->with(self::RELACIONES)
            ->when($request->string('buscar')->trim()->value(), fn ($q, $texto) => $q->where(fn ($q) => $q
                ->whereHas('usuario', fn ($u) => $u->whereLike('nombre', "%{$texto}%")->orWhereLike('usuario', "%{$texto}%"))
                ->orWhereHas('permiso', fn ($p) => $p->whereLike('nombre', "%{$texto}%"))))
            ->when($request->query('estado'), fn ($q, $estado) => $q->enEstado($estado))
            ->when($request->integer('usuario_id'), fn ($q, $id) => $q->where('usuario_id', $id))
            ->orderByDesc('inicia_en')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return PermisoExcepcionalRecurso::collection($permisos);
    }

    public function show(PermisoExcepcional $permisoExcepcional): PermisoExcepcionalRecurso
    {
        Gate::authorize('viewAny', PermisoExcepcional::class);

        return new PermisoExcepcionalRecurso($permisoExcepcional->load(self::RELACIONES));
    }

    public function store(OtorgarPermisoExcepcionalSolicitud $solicitud): JsonResponse
    {
        $permiso = $this->servicio->otorgar($solicitud->validated(), $solicitud->user());

        return (new PermisoExcepcionalRecurso($permiso->load(self::RELACIONES)))->response()->setStatusCode(201);
    }

    public function revocar(RevocarPermisoExcepcionalSolicitud $solicitud, PermisoExcepcional $permisoExcepcional): PermisoExcepcionalRecurso
    {
        $this->servicio->revocar($permisoExcepcional, $solicitud->user(), $solicitud->string('motivo_revocacion'));

        return new PermisoExcepcionalRecurso($permisoExcepcional->load(self::RELACIONES));
    }
}
