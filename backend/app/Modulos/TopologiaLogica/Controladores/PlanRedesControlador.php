<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Servicios\ServicioPlanRedes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Redes IP: el plan con sus IP usadas y libres, y las reservas. Las redes se registran en SubredControlador. */
class PlanRedesControlador extends Controller
{
    public function __construct(private ServicioPlanRedes $plan) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Subred::class);

        return response()->json(['data' => $this->plan->listar($request->user())]);
    }

    public function show(Request $request, Subred $subred): JsonResponse
    {
        Gate::authorize('viewAny', Subred::class);

        return response()->json(['data' => $this->plan->detalle($subred, $request->user())]);
    }

    public function reservar(Request $request, Subred $subred): JsonResponse
    {
        Gate::authorize('update', $subred);
        $datos = $request->validate([
            'direccion' => ['required', 'ipv4'],
            'motivo' => ['required', 'string', 'max:150'],
        ], [
            'direccion.*' => 'Escriba una IP válida (por ejemplo 192.168.1.50).',
            'motivo.required' => 'Escriba para qué se reserva.',
        ]);
        $this->plan->reservar($subred, $datos['direccion'], $datos['motivo']);

        return response()->json(['data' => $this->plan->detalle($subred->refresh(), $request->user())], 201);
    }

    public function quitarReserva(AsignacionIp $reserva): Response
    {
        Gate::authorize('update', $reserva->subred);
        abort_if($reserva->interfaz_id !== null, 404);
        $reserva->delete();

        return response()->noContent();
    }

    public function routers(Request $request, Subred $subred): JsonResponse
    {
        Gate::authorize('update', $subred);

        return response()->json(['data' => $this->plan->routersPara($subred, $request->user())]);
    }

    public function usarEnRouter(Request $request, Subred $subred): JsonResponse
    {
        $datos = $request->validate(['dispositivo_id' => ['required', 'integer', 'exists:dispositivos,id']], ['dispositivo_id.*' => 'Elija el router.']);
        $router = Dispositivo::with('modelo.tipo')->findOrFail($datos['dispositivo_id']);
        Gate::authorize('direccionar', $router);
        abort_unless($router->modelo->tipo->icono === 'router', 422, 'Solo un router tiene red LAN y DHCP.');
        $this->plan->usarEnRouter($subred, $router);

        return response()->json(['data' => $this->plan->detalle($subred, $request->user())]);
    }

    /** IP libres para anotarle una al equipo. */
    public function libres(Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);

        return response()->json(['data' => $this->plan->libresPara($dispositivo)]);
    }
}
