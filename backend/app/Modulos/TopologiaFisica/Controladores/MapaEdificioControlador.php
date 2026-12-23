<?php

namespace App\Modulos\TopologiaFisica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaFisica\Servicios\ServicioCableadoVertical;
use App\Modulos\TopologiaFisica\Servicios\ServicioMapaEdificio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Mapa del edificio: entrada a la topología física (RF-20).
 */
class MapaEdificioControlador extends Controller
{
    public function __construct(private ServicioMapaEdificio $servicio) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->tienePermiso('consultas.ver') || $request->user()->tienePermiso('consultas.institucion'), 403);

        return response()->json(['data' => $this->servicio->edificios($request->user())]);
    }

    public function show(Request $request, Edificio $edificio): JsonResponse
    {
        Gate::authorize('view', $edificio);

        return response()->json(['data' => $this->servicio->mapa($edificio, $request->user())]);
    }

    /** Cableado vertical entre los racks de cada piso (backbone del edificio). */
    public function cableadoVertical(Request $request, Edificio $edificio, ServicioCableadoVertical $cableado): JsonResponse
    {
        Gate::authorize('view', $edificio);

        return response()->json(['data' => $cableado->cableado($edificio, $request->user())]);
    }

    /** ?tipo_cable_id: equipos de cada piso con puertos libres para ese cable (conectar con otro piso). */
    public function destinosCable(Request $request, Edificio $edificio, ServicioCableadoVertical $cableado): JsonResponse
    {
        Gate::authorize('view', $edificio);
        $request->validate(['tipo_cable_id' => ['required', 'integer']]);
        $cable = TipoCable::findOrFail($request->integer('tipo_cable_id'));

        return response()->json(['data' => $cableado->destinos($edificio, $cable, $request->user())]);
    }
}
