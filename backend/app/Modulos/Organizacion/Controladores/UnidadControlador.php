<?php

namespace App\Modulos\Organizacion\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use App\Modulos\Organizacion\Recursos\UnidadRecurso;
use App\Modulos\Organizacion\Servicios\ServicioOrganizacion;
use App\Modulos\Organizacion\Solicitudes\GuardarUnidadSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class UnidadControlador extends Controller
{
    public function __construct(private ServicioOrganizacion $servicio) {}

    /** Todas las unidades (son pocas): el frontend arma el árbol. ?estado=activos|inactivos */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', UnidadOrganizacional::class);

        $unidades = UnidadOrganizacional::query()
            ->withCount([
                'subunidades' => fn ($q) => $q->where('activo', true),
                'custodios' => fn ($q) => $q->where('activo', true),
                'ambientes' => fn ($q) => $q->whereNull('dado_de_baja_en'),
            ])
            ->when($request->query('estado') === 'activos', fn ($q) => $q->where('activo', true))
            ->when($request->query('estado') === 'inactivos', fn ($q) => $q->where('activo', false))
            ->orderBy('nombre')
            ->get();

        return UnidadRecurso::collection($unidades);
    }

    /** Ambientes a su cargo que el usuario puede ver, con su ubicación completa. */
    public function ambientes(Request $request, UnidadOrganizacional $unidad, ServicioAccesoInfraestructura $acceso): JsonResponse
    {
        Gate::authorize('viewAny', UnidadOrganizacional::class);

        $ambientes = $acceso->filtrarVisibles(Ambiente::query(), $request->user(), Ambiente::NIVEL)
            ->where('unidad_organizacional_id', $unidad->id)
            ->whereNull('dado_de_baja_en')
            ->with('piso.edificio.sede')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Ambiente $a) => [
                'id' => $a->id,
                'nombre' => $a->nombre,
                'piso_id' => $a->piso_id,
                'lugar' => "{$a->piso->nombre} · {$a->piso->edificio->nombre} · {$a->piso->edificio->sede->nombre}",
            ]);

        return response()->json(['data' => $ambientes]);
    }

    public function store(GuardarUnidadSolicitud $solicitud): JsonResponse
    {
        $unidad = $this->servicio->crearUnidad($solicitud->validated());

        return (new UnidadRecurso($unidad->refresh()))->response()->setStatusCode(201);
    }

    public function update(GuardarUnidadSolicitud $solicitud, UnidadOrganizacional $unidad): UnidadRecurso
    {
        return new UnidadRecurso($this->servicio->actualizarUnidad($unidad, $solicitud->validated() + ['codigo' => null, 'padre_id' => null]));
    }

    public function desactivar(UnidadOrganizacional $unidad): UnidadRecurso
    {
        Gate::authorize('update', $unidad);
        $this->servicio->desactivarUnidad($unidad);

        return new UnidadRecurso($unidad);
    }

    public function activar(UnidadOrganizacional $unidad): UnidadRecurso
    {
        Gate::authorize('update', $unidad);
        $this->servicio->activarUnidad($unidad);

        return new UnidadRecurso($unidad);
    }
}
