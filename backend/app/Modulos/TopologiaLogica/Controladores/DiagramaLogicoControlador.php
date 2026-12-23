<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaLogica\Servicios\ServicioDiagramaLogico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Diagrama lógico del ambiente (RF-25). Guardar solo cambia la disposición.
 */
class DiagramaLogicoControlador extends Controller
{
    public function __construct(private ServicioDiagramaLogico $servicio) {}

    public function show(Request $request, Ambiente $ambiente): JsonResponse
    {
        Gate::authorize('view', $ambiente);

        return response()->json(['data' => $this->servicio->diagrama($ambiente, $request->user())]);
    }

    public function update(Request $request, Ambiente $ambiente): JsonResponse
    {
        abort_unless($request->user()->tienePermisoEn('direccionamiento.gestionar', Ambiente::NIVEL, $ambiente->id), 403);
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'posiciones' => ['present', 'array', 'max:3000'],
            'posiciones.*.x' => ['required', 'integer', 'between:-50000,50000'],
            'posiciones.*.y' => ['required', 'integer', 'between:-50000,50000'],
            'agregados' => ['sometimes', 'array', 'max:500'],
            'agregados.*' => ['integer', Rule::exists('dispositivos', 'id')->whereNot('estado', 'dado_de_baja')],
        ]);
        $this->servicio->guardar($ambiente, $datos['posiciones'], $datos['version'], $request->user(), $datos['agregados'] ?? null);

        return response()->json(['data' => $this->servicio->diagrama($ambiente, $request->user())]);
    }
}
