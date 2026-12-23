<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Recursos\DominioRecurso;
use App\Modulos\TopologiaLogica\Servicios\ServicioDominios;
use App\Modulos\TopologiaLogica\Solicitudes\GuardarDominioSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Dominios de direccionamiento (RF-51).
 */
class DominioControlador extends Controller
{
    public function __construct(private ServicioDominios $servicio) {}

    /** Son pocos: sin paginación; el de por defecto primero. */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', DominioDireccionamiento::class);

        return DominioRecurso::collection(
            DominioDireccionamiento::withCount(['vlans', 'subredes'])->orderByDesc('por_defecto')->orderBy('nombre')->get(),
        );
    }

    public function store(GuardarDominioSolicitud $solicitud): JsonResponse
    {
        return (new DominioRecurso($this->servicio->guardar($solicitud->validated())))->response()->setStatusCode(201);
    }

    public function update(GuardarDominioSolicitud $solicitud, DominioDireccionamiento $dominio): DominioRecurso
    {
        return new DominioRecurso($this->servicio->guardar($solicitud->validated(), $dominio));
    }

    public function destroy(DominioDireccionamiento $dominio): Response
    {
        Gate::authorize('delete', $dominio);
        $this->servicio->eliminar($dominio);

        return response()->noContent();
    }
}
