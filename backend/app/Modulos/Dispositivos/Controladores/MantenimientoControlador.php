<?php

namespace App\Modulos\Dispositivos\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Adjunto;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Modelos\Mantenimiento;
use App\Modulos\Dispositivos\Recursos\AdjuntoRecurso;
use App\Modulos\Dispositivos\Recursos\MantenimientoRecurso;
use App\Modulos\Dispositivos\Servicios\ServicioMantenimientos;
use App\Modulos\Dispositivos\Solicitudes\GuardarMantenimientoSolicitud;
use App\Modulos\Dispositivos\Solicitudes\SubirAdjuntoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Mantenimientos (RF-15) y adjuntos (RF-49) de un dispositivo.
 */
class MantenimientoControlador extends Controller
{
    public function __construct(private ServicioMantenimientos $servicio) {}

    public function index(Dispositivo $dispositivo): AnonymousResourceCollection
    {
        Gate::authorize('view', $dispositivo);

        return MantenimientoRecurso::collection($dispositivo->mantenimientos()->with('responsable', 'adjuntos')->get());
    }

    public function store(GuardarMantenimientoSolicitud $solicitud, Dispositivo $dispositivo): JsonResponse
    {
        $mantenimiento = $this->servicio->registrar($dispositivo, $solicitud->validated(), $solicitud->user());

        return (new MantenimientoRecurso($mantenimiento->load('responsable', 'adjuntos')))->response()->setStatusCode(201);
    }

    public function update(GuardarMantenimientoSolicitud $solicitud, Dispositivo $dispositivo, int $mantenimiento): MantenimientoRecurso
    {
        $mantenimiento = $this->servicio->actualizar($dispositivo->mantenimientos()->findOrFail($mantenimiento), $solicitud->validated());

        return new MantenimientoRecurso($mantenimiento->load('responsable', 'adjuntos'));
    }

    public function adjuntos(Dispositivo $dispositivo): AnonymousResourceCollection
    {
        Gate::authorize('view', $dispositivo);

        return AdjuntoRecurso::collection($dispositivo->adjuntos);
    }

    /** Sin mantenimiento: archivo del dispositivo. */
    public function adjuntar(SubirAdjuntoSolicitud $solicitud, Dispositivo $dispositivo, ?int $mantenimiento = null): JsonResponse
    {
        $dueno = $mantenimiento ? $dispositivo->mantenimientos()->findOrFail($mantenimiento) : $dispositivo;
        if ($dueno instanceof Mantenimiento) {
            Gate::authorize('operar', $dispositivo);
        }
        $adjunto = $this->servicio->adjuntar($dueno, $solicitud->file('archivo'), $solicitud->user());

        return (new AdjuntoRecurso($adjunto))->response()->setStatusCode(201);
    }

    public function descargar(Adjunto $adjunto): StreamedResponse
    {
        Gate::authorize('view', $adjunto->dispositivo());

        return Storage::disk('local')->download($adjunto->ruta, $adjunto->nombre_original, ['Content-Type' => $adjunto->tipo_mime]);
    }

    public function eliminarAdjunto(Adjunto $adjunto): Response
    {
        $dueno = $adjunto->adjuntable;
        Gate::authorize($dueno instanceof Mantenimiento ? 'operar' : 'adjuntar', $adjunto->dispositivo());
        $this->servicio->eliminarAdjunto($adjunto);

        return response()->noContent();
    }
}
