<?php

namespace App\Modulos\Catalogo\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Recursos\ModeloRecurso;
use App\Modulos\Catalogo\Servicios\ServicioModelos;
use App\Modulos\Catalogo\Solicitudes\FusionarModeloSolicitud;
use App\Modulos\Catalogo\Solicitudes\GuardarModeloSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ModeloControlador extends Controller
{
    public function __construct(private ServicioModelos $servicio) {}

    /** ?buscar, ?marca_id, ?tipo_id, ?revision=por_revisar, ?por_pagina (máx. 100) */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ModeloDispositivo::class);

        $modelos = ModeloDispositivo::query()
            ->with('tipo', 'fabricante', 'creador')
            ->withCount('puertos', 'dispositivos')
            ->when($request->string('buscar')->trim()->value(), fn ($q, $texto) => $q->whereLike('nombre', "%{$texto}%"))
            ->when($request->integer('marca_id'), fn ($q, $id) => $q->where('fabricante_id', $id))
            ->when($request->integer('tipo_id'), fn ($q, $id) => $q->where('tipo_dispositivo_id', $id))
            ->when($request->query('revision') === ModeloDispositivo::POR_REVISAR, fn ($q) => $q->where('estado_revision', ModeloDispositivo::POR_REVISAR))
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(min(max($request->integer('por_pagina', 15), 1), 100))
            ->withQueryString();

        return ModeloRecurso::collection($modelos);
    }

    public function show(ModeloDispositivo $modelo): ModeloRecurso
    {
        Gate::authorize('view', $modelo);

        return $this->recurso($modelo);
    }

    public function store(GuardarModeloSolicitud $solicitud): JsonResponse
    {
        $usuario = $solicitud->user();
        $modelo = $this->servicio->crear($solicitud->validated(), $usuario, porRevisar: ! $usuario->can('create', ModeloDispositivo::class));

        return $this->recurso($modelo)->response()->setStatusCode(201);
    }

    public function update(GuardarModeloSolicitud $solicitud, ModeloDispositivo $modelo): ModeloRecurso
    {
        return $this->recurso($this->servicio->actualizar($modelo, $solicitud->validated() + ['unidades_rack' => null]));
    }

    /** Lo deja aprobado, tal como está (RF-50). */
    public function aprobar(ModeloDispositivo $modelo): ModeloRecurso
    {
        Gate::authorize('validar', ModeloDispositivo::class);

        return $this->recurso($this->servicio->aprobar($modelo));
    }

    /** Sus dispositivos pasan al modelo destino y el modelo por revisar se elimina (RN-49). */
    public function fusionar(FusionarModeloSolicitud $solicitud, ModeloDispositivo $modelo): ModeloRecurso
    {
        $destino = ModeloDispositivo::findOrFail($solicitud->integer('destino_id'));

        return $this->recurso($this->servicio->fusionar($modelo, $destino, $solicitud->user()));
    }

    public function destroy(ModeloDispositivo $modelo): Response
    {
        Gate::authorize('delete', $modelo);
        $this->servicio->eliminar($modelo);

        return response()->noContent();
    }

    private function recurso(ModeloDispositivo $modelo): ModeloRecurso
    {
        return new ModeloRecurso($modelo->load('tipo', 'fabricante', 'puertos', 'creador')->loadCount('dispositivos'));
    }
}
