<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Servicios\ServicioPlanos;
use App\Modulos\Infraestructura\Solicitudes\CopiarPlanoSolicitud;
use App\Modulos\Infraestructura\Solicitudes\FondoPlanoSolicitud;
use App\Modulos\Infraestructura\Solicitudes\GuardarDibujoSolicitud;
use App\Modulos\Infraestructura\Solicitudes\GuardarPlanoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plano de un piso (RF-07, RF-34, RF-36): lo ve quien ve el piso y lo edita quien gestiona planos ahí.
 */
class PlanoControlador extends Controller
{
    public function __construct(private ServicioPlanos $servicio) {}

    public function show(Request $request, Piso $piso): JsonResponse
    {
        Gate::authorize('view', $piso);

        return $this->respuesta($request, $piso);
    }

    public function update(GuardarPlanoSolicitud $solicitud, Piso $piso): JsonResponse
    {
        $this->servicio->guardar($piso, $solicitud->validated('ambientes', []), $solicitud->validated('dispositivos', []), $solicitud->integer('version'), $solicitud->validated('fondo'));

        return $this->respuesta($solicitud, $piso->refresh());
    }

    public function guardarDibujo(GuardarDibujoSolicitud $solicitud, Piso $piso): JsonResponse
    {
        $this->servicio->guardarDibujo($piso, $solicitud->dibujo(), $solicitud->integer('version'), $solicitud->validated('ambientes', []), $solicitud->validated('dispositivos', []));

        return $this->respuesta($solicitud, $piso->refresh());
    }

    public function subirFondo(FondoPlanoSolicitud $solicitud, Piso $piso): JsonResponse
    {
        $this->servicio->subirFondo($piso, $solicitud->file('archivo'));

        return $this->respuesta($solicitud, $piso->refresh());
    }

    public function fondo(Piso $piso): StreamedResponse
    {
        Gate::authorize('view', $piso);
        abort_unless($piso->plano_fondo_ruta && Storage::disk('local')->exists($piso->plano_fondo_ruta), 404, 'El plano no tiene fondo.');

        return Storage::disk('local')->response($piso->plano_fondo_ruta);
    }

    public function quitarFondo(Request $request, Piso $piso): JsonResponse
    {
        Gate::authorize('editarPlano', $piso);
        $this->servicio->quitarFondo($piso);

        return $this->respuesta($request, $piso->refresh());
    }

    public function copiar(CopiarPlanoSolicitud $solicitud, Piso $piso): JsonResponse
    {
        $copiados = $this->servicio->copiar($piso, Piso::findOrFail($solicitud->integer('piso_id')));

        return $this->respuesta($solicitud, $piso->refresh(), ['copiados' => $copiados]);
    }

    private function respuesta(Request $request, Piso $piso, array $extra = []): JsonResponse
    {
        return response()->json(['data' => $this->servicio->plano($piso, $request->user())] + $extra);
    }
}
