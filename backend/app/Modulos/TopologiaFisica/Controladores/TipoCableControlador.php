<?php

namespace App\Modulos\TopologiaFisica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaFisica\Recursos\TipoCableRecurso;
use App\Modulos\TopologiaFisica\Servicios\ServicioTiposCable;
use App\Modulos\TopologiaFisica\Solicitudes\GuardarTipoCableSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Tipos de cable y categorías (RF-55): los gestiona el administrador y los usa quien conecta.
 */
class TipoCableControlador extends Controller
{
    public function __construct(private ServicioTiposCable $servicio) {}

    /** Son pocos: sin paginación. */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', TipoCable::class);

        return TipoCableRecurso::collection(
            TipoCable::with(['categorias' => fn ($q) => $q->withCount('conexiones')])->withCount('conexiones')->orderBy('nombre')->get(),
        );
    }

    public function store(GuardarTipoCableSolicitud $solicitud): JsonResponse
    {
        return (new TipoCableRecurso($this->servicio->guardar($solicitud->validated())))->response()->setStatusCode(201);
    }

    public function update(GuardarTipoCableSolicitud $solicitud, TipoCable $tipoCable): TipoCableRecurso
    {
        return new TipoCableRecurso($this->servicio->guardar($solicitud->validated(), $tipoCable));
    }

    public function destroy(TipoCable $tipoCable): Response
    {
        Gate::authorize('delete', $tipoCable);
        $this->servicio->eliminar($tipoCable);

        return response()->noContent();
    }
}
