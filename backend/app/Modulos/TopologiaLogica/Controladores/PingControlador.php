<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Servicios\ServicioPing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Prueba de conexión entre equipos. Solo consulta: la usa quien puede ver los dos equipos. */
class PingControlador extends Controller
{
    public function __construct(private ServicioPing $ping) {}

    /** Sin destino se prueba la salida a internet. */
    public function probar(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('view', $dispositivo);
        $datos = $request->validate([
            'destino' => ['nullable', 'integer', 'exists:dispositivos,id', Rule::notIn([$dispositivo->id])],
        ], ['destino.not_in' => 'Elija otro equipo: el origen y el destino son el mismo.', 'destino.*' => 'Ese equipo no existe.']);
        $destino = isset($datos['destino']) ? Dispositivo::findOrFail($datos['destino']) : null;
        if ($destino) {
            Gate::authorize('view', $destino);
        }

        return response()->json(['data' => $this->ping->probar($dispositivo, $destino, $request->user())]);
    }

    /** Equipos con IP que se pueden elegir como destino, por nombre o por IP. */
    public function destinos(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Dispositivo::class);
        $datos = $request->validate(['buscar' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $this->ping->destinos($datos['buscar'], $request->user())]);
    }
}
