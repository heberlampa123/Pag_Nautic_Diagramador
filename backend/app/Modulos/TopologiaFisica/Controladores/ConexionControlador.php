<?php

namespace App\Modulos\TopologiaFisica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaFisica\Recursos\ConexionRecurso;
use App\Modulos\TopologiaFisica\Servicios\ServicioConexiones;
use App\Modulos\TopologiaFisica\Servicios\ServicioRecorrido;
use App\Modulos\TopologiaFisica\Solicitudes\ColorCablesSolicitud;
use App\Modulos\TopologiaFisica\Solicitudes\ConectarSolicitud;
use App\Modulos\TopologiaFisica\Solicitudes\DatosCableSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Conexiones físicas (RF-18, RF-19, RF-38).
 */
class ConexionControlador extends Controller
{
    private const RELACIONES = ['tipoCable', 'categoriaCable', 'extremos.interfaz.dispositivo.ambiente.piso.edificio'];

    public function __construct(private ServicioConexiones $servicio) {}

    /** ?historial=1 incluye las desconectadas. */
    public function index(Request $request, Dispositivo $dispositivo): AnonymousResourceCollection
    {
        Gate::authorize('view', $dispositivo);
        ConexionRecurso::$desde = $dispositivo->id;

        return ConexionRecurso::collection(
            Conexion::delDispositivo($dispositivo->id)
                ->when(! $request->boolean('historial'), fn ($q) => $q->vigentes())
                ->with(self::RELACIONES)
                ->orderByRaw('fin_en IS NOT NULL')->orderByDesc('inicio_en')
                ->get(),
        );
    }

    /** ?tipo_cable_id, ?tramo: puertos físicos con su disponibilidad para ese cable (RN-44). */
    public function puertos(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('view', $dispositivo);
        $request->validate(['tipo_cable_id' => ['nullable', 'integer'], 'tramo' => ['nullable', Rule::in(array_keys(Conexion::TRAMOS))]]);
        $cable = $request->integer('tipo_cable_id') ? TipoCable::findOrFail($request->integer('tipo_cable_id')) : null;

        return response()->json(['data' => [
            'puede_conectar' => $request->user()->can('conectar', $dispositivo),
            // Asignar VLAN a sus puertos (RF-40).
            'puede_vlan' => $request->user()->can('direccionar', $dispositivo),
            'puertos' => $this->servicio->puertos($dispositivo, $cable, $request->query('tramo')),
        ]]);
    }

    public function store(ConectarSolicitud $solicitud): JsonResponse
    {
        $conexion = $this->servicio->conectar($solicitud->datos(), $solicitud->user());

        return $this->recurso($conexion)->response()->setStatusCode(201);
    }

    public function show(Conexion $conexion): ConexionRecurso
    {
        foreach ($this->servicio->dispositivos($conexion) as $d) {
            Gate::authorize('view', $d);
        }

        return $this->recurso($conexion);
    }

    public function update(DatosCableSolicitud $solicitud, Conexion $conexion): ConexionRecurso
    {
        return $this->recurso($this->servicio->completar($conexion, $solicitud->validated(), $solicitud->user()));
    }

    /** Color real de uno o varios cables; null vuelve al de su tipo. */
    public function color(ColorCablesSolicitud $solicitud): Response
    {
        $this->servicio->colorear($solicitud->validated('conexiones'), $solicitud->validated('color'), $solicitud->user());

        return response()->noContent();
    }

    public function desconectar(Request $request, Conexion $conexion): ConexionRecurso
    {
        abort_unless($request->user()->tienePermiso('conexiones.gestionar'), 403);
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:500']], ['motivo.max' => 'El motivo admite hasta 500 caracteres.']);

        return $this->recurso($this->servicio->desconectar($conexion, $datos['motivo'] ?? null, $request->user()));
    }

    public function reemplazar(ConectarSolicitud $solicitud, Conexion $conexion): JsonResponse
    {
        $nueva = $this->servicio->reemplazar($conexion, $solicitud->datos(), $solicitud->input('motivo'), $solicitud->user());

        return $this->recurso($nueva)->response()->setStatusCode(201);
    }

    /** Cadena completa del enlace a través de los pasivos (RF-21). */
    public function recorrido(Request $request, Conexion $conexion, ServicioRecorrido $recorridos): JsonResponse
    {
        $dispositivos = $this->servicio->dispositivos($conexion);
        abort_unless(collect($dispositivos)->contains(fn ($d) => $request->user()->can('view', $d)), 403);

        return response()->json(['data' => $recorridos->recorrido($conexion, $request->user())]);
    }

    public function etiqueta(Conexion $conexion): JsonResponse
    {
        abort_unless(request()->user()->tienePermiso('conexiones.gestionar'), 403);

        return response()->json(['data' => ['etiqueta' => $this->servicio->etiquetaPropuesta($conexion)]]);
    }

    private function recurso(Conexion $conexion): ConexionRecurso
    {
        ConexionRecurso::$desde = null;

        return new ConexionRecurso($conexion->fresh(self::RELACIONES));
    }
}
