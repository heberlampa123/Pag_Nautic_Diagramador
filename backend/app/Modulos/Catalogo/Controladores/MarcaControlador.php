<?php

namespace App\Modulos\Catalogo\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Recursos\MarcaRecurso;
use App\Modulos\Catalogo\Servicios\ServicioModelos;
use App\Modulos\Catalogo\Solicitudes\GuardarMarcaSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MarcaControlador extends Controller
{
    /** Son pocas: sin paginación. */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Fabricante::class);

        return MarcaRecurso::collection(Fabricante::withCount('modelos')->orderBy('nombre')->get());
    }

    public function store(GuardarMarcaSolicitud $solicitud): JsonResponse
    {
        return (new MarcaRecurso(Fabricante::create($solicitud->validated())))->response()->setStatusCode(201);
    }

    public function update(GuardarMarcaSolicitud $solicitud, Fabricante $marca): MarcaRecurso
    {
        $marca->update($solicitud->validated());

        return new MarcaRecurso($marca);
    }

    public function destroy(Fabricante $marca, ServicioModelos $servicio): Response
    {
        Gate::authorize('delete', $marca);
        $servicio->eliminarMarca($marca);

        return response()->noContent();
    }
}
