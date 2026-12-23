<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Recursos\LugarRecurso;
use App\Modulos\Infraestructura\Solicitudes\GuardarAmbienteSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AmbienteControlador extends ControladorLugar
{
    protected function parametro(): string
    {
        return 'ambiente';
    }

    /** El área común va primero. */
    public function index(Request $request, Piso $piso): AnonymousResourceCollection
    {
        Gate::authorize('view', $piso);

        return $this->listar(
            $piso->ambientes()->with(['tipo', 'unidad'])->orderByDesc('es_area_comun')->orderBy('nombre')->getQuery(),
            $request,
            Ambiente::NIVEL,
        );
    }

    public function store(GuardarAmbienteSolicitud $solicitud, Piso $piso): JsonResponse
    {
        $ambiente = $this->servicio->crearAmbiente($piso, $solicitud->validated());

        return (new LugarRecurso($ambiente->load(['tipo', 'unidad'])))->conRuta()->response()->setStatusCode(201);
    }

    public function update(GuardarAmbienteSolicitud $solicitud, Ambiente $ambiente): LugarRecurso
    {
        $this->servicio->actualizar($ambiente, $solicitud->validated());

        return (new LugarRecurso($ambiente->load(['tipo', 'unidad'])))->conRuta();
    }

    /** Tipos que el usuario puede elegir (sin "Áreas comunes", que usa el sistema). */
    public function tipos(): JsonResponse
    {
        Gate::authorize('viewAny', Ambiente::class);

        return response()->json([
            'data' => TipoAmbiente::where('nombre', '!=', TipoAmbiente::AREAS_COMUNES)->orderBy('nombre')->get(['id', 'nombre', 'es_tecnico']),
        ]);
    }
}
