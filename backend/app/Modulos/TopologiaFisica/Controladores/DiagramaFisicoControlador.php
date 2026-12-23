<?php

namespace App\Modulos\TopologiaFisica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\TopologiaFisica\Modelos\TrazoCable;
use App\Modulos\TopologiaFisica\Servicios\ServicioDiagramaFisico;
use App\Modulos\TopologiaFisica\Solicitudes\GuardarTrazoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Topología física de un piso (RF-20).
 */
class DiagramaFisicoControlador extends Controller
{
    public function __construct(private ServicioDiagramaFisico $servicio) {}

    /** Topología de todo el piso, de solo lectura. */
    public function piso(Request $request, Piso $piso): JsonResponse
    {
        Gate::authorize('view', $piso);

        return response()->json(['data' => $this->servicio->diagramaPiso($piso, $request->user())]);
    }

    /** Puntos de quiebre de un cable, en coordenadas del plano del piso (compartidos por quienes lo ven). */
    public function trazoPiso(GuardarTrazoSolicitud $solicitud, Piso $piso): JsonResponse
    {
        abort_unless(ServicioDiagramaFisico::puedeMoldearPiso($solicitud->user(), $piso), 403);
        TrazoCable::guardar('piso:'.$piso->id, $solicitud->validated('enlace'), $solicitud->validated('puntos'));

        return response()->json(['data' => TrazoCable::deVista('piso:'.$piso->id)]);
    }
}
