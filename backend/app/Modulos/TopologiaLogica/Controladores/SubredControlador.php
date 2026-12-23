<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Recursos\SubredRecurso;
use App\Modulos\TopologiaLogica\Servicios\ServicioSubredes;
use App\Modulos\TopologiaLogica\Servicios\ServicioTablaInstitucional;
use App\Modulos\TopologiaLogica\Solicitudes\GuardarSubredSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Subredes con su VLAN, puerta de enlace y rangos DHCP (RF-22, RF-52).
 */
class SubredControlador extends Controller
{
    public function __construct(private ServicioSubredes $servicio) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Subred::class);
        $request->validate(['dominio_id' => ['nullable', 'integer'], 'vlan_id' => ['nullable', 'integer']]);

        return SubredRecurso::collection(
            Subred::with(['dominio', 'vlan', 'rangos.servidor'])
                ->withCount(['asignaciones as usadas_count' => fn ($q) => $q->where('modo', '!=', 'dinamica'), 'asignaciones as dinamicas_count' => fn ($q) => $q->where('modo', 'dinamica')])
                ->when($request->integer('dominio_id'), fn ($q, $id) => $q->where('dominio_direccionamiento_id', $id))
                ->when($request->integer('vlan_id'), fn ($q, $id) => $q->where('vlan_id', $id))
                ->orderBy('dominio_direccionamiento_id')->orderBy('red')->get(),
        );
    }

    /** Tabla institucional de VLAN y subredes (RF-47). */
    public function tabla(Request $request, ServicioTablaInstitucional $tabla): JsonResponse
    {
        Gate::authorize('viewAny', Subred::class);
        $request->validate(['dominio_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $tabla->filas($request->integer('dominio_id') ?: null)]);
    }

    public function store(GuardarSubredSolicitud $solicitud): JsonResponse
    {
        return (new SubredRecurso($this->servicio->guardar($solicitud->validated())))->response()->setStatusCode(201);
    }

    public function update(GuardarSubredSolicitud $solicitud, Subred $subred): SubredRecurso
    {
        return new SubredRecurso($this->servicio->guardar($solicitud->validated(), $subred));
    }

    public function destroy(Subred $subred): Response
    {
        Gate::authorize('delete', $subred);
        $this->servicio->eliminar($subred);

        return response()->noContent();
    }
}
