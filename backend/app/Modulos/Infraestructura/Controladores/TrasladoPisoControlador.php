<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Servicios\ServicioTrasladoPiso;
use App\Modulos\Infraestructura\Solicitudes\TrasladarPisoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TrasladoPisoControlador extends Controller
{
    public function __construct(private ServicioTrasladoPiso $servicio) {}

    public function resumen(Piso $piso): JsonResponse
    {
        Gate::authorize('view', $piso);

        return response()->json(['data' => $this->servicio->resumen($piso)]);
    }

    public function ejecutar(TrasladarPisoSolicitud $solicitud, Piso $piso): JsonResponse
    {
        $datos = $solicitud->validated();
        if ($datos['accion'] === 'copiar') {
            $destino = $this->servicio->copiar($piso, $datos);
            $resultado = ['ambientes' => $destino->hijos()->count(), 'dispositivos' => 0, 'renombrados' => 0];
        } else {
            $resultado = $datos['accion'] === 'trasladar'
                ? $this->servicio->trasladar($piso, $datos, $solicitud->user())
                : $this->servicio->intercambiar($piso, $datos, $solicitud->user());
            $destino = $resultado['piso'];
            unset($resultado['piso']);
        }

        return response()->json(['data' => [
            'piso' => ['id' => $destino->id, 'nombre' => $destino->nombre, 'edificio_id' => $destino->edificio_id],
            ...$resultado,
        ]]);
    }
}
