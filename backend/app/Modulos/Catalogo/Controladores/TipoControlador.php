<?php

namespace App\Modulos\Catalogo\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Recursos\TipoRecurso;
use App\Modulos\Catalogo\Servicios\ServicioCatalogo;
use App\Modulos\Catalogo\Solicitudes\GuardarTipoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TipoControlador extends Controller
{
    public function __construct(private ServicioCatalogo $servicio) {}

    /** ?categoria_id. Son pocos: sin paginación. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', TipoDispositivo::class);

        $tipos = TipoDispositivo::query()
            ->with('categoria')
            ->withCount('atributos', 'modelos')
            ->when($request->integer('categoria_id'), fn ($q, $id) => $q->where('categoria_dispositivo_id', $id))
            ->orderBy('nombre')
            ->get();

        return TipoRecurso::collection($tipos);
    }

    public function show(TipoDispositivo $tipo): TipoRecurso
    {
        Gate::authorize('view', $tipo);

        return $this->recurso($tipo);
    }

    public function store(GuardarTipoSolicitud $solicitud): JsonResponse
    {
        return $this->recurso($this->servicio->crearTipo($solicitud->validated()))->response()->setStatusCode(201);
    }

    public function update(GuardarTipoSolicitud $solicitud, TipoDispositivo $tipo): TipoRecurso
    {
        return $this->recurso($this->servicio->actualizarTipo($tipo, $solicitud->validated() + ['prefijo_nombre' => null]));
    }

    public function destroy(TipoDispositivo $tipo): Response
    {
        Gate::authorize('delete', $tipo);
        $this->servicio->eliminarTipo($tipo);

        return response()->noContent();
    }

    private function recurso(TipoDispositivo $tipo): TipoRecurso
    {
        return new TipoRecurso($tipo->load('categoria', 'atributos')->loadCount('modelos'));
    }
}
