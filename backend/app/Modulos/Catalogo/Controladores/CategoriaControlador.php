<?php

namespace App\Modulos\Catalogo\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Recursos\CategoriaRecurso;
use App\Modulos\Catalogo\Servicios\ServicioCatalogo;
use App\Modulos\Catalogo\Solicitudes\GuardarCategoriaSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CategoriaControlador extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CategoriaDispositivo::class);

        return CategoriaRecurso::collection(CategoriaDispositivo::withCount('tipos')->orderBy('nombre')->get());
    }

    public function store(GuardarCategoriaSolicitud $solicitud): JsonResponse
    {
        return (new CategoriaRecurso(CategoriaDispositivo::create($solicitud->validated())))->response()->setStatusCode(201);
    }

    public function update(GuardarCategoriaSolicitud $solicitud, CategoriaDispositivo $categoria): CategoriaRecurso
    {
        $categoria->update($solicitud->validated());

        return new CategoriaRecurso($categoria);
    }

    public function destroy(CategoriaDispositivo $categoria, ServicioCatalogo $servicio): Response
    {
        Gate::authorize('delete', $categoria);
        $servicio->eliminarCategoria($categoria);

        return response()->noContent();
    }
}
