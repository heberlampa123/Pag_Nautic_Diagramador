<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Servicios\ServicioAlertas;
use App\Modulos\TopologiaLogica\Servicios\ServicioSugerencias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Sugerencias de subred e IP y alertas de direccionamiento (RF-24, RN-47).
 */
class AlertasControlador extends Controller
{
    public function __construct(private ServicioAlertas $alertas, private ServicioSugerencias $sugerencias) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['dispositivo_id' => ['nullable', 'integer']]);
        if ($id = $request->integer('dispositivo_id')) {
            Gate::authorize('view', Dispositivo::findOrFail($id));
        } else {
            Gate::authorize('viewAny', Subred::class);
        }

        return response()->json(['data' => $this->alertas->alertas($id ?: null)]);
    }

    public function sugerencia(Request $request, Dispositivo $dispositivo, int $interfaz): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $request->validate(['subred_id' => ['nullable', 'integer', 'exists:subredes,id']]);

        return response()->json(['data' => $this->sugerencias->sugerir(
            $dispositivo->interfaces()->findOrFail($interfaz),
            $request->integer('subred_id') ? Subred::find($request->integer('subred_id')) : null,
        )]);
    }
}
