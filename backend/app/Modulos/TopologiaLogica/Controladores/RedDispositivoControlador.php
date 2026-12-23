<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Recursos\InterfazRedRecurso;
use App\Modulos\TopologiaLogica\Servicios\ServicioDireccionesIp;
use App\Modulos\TopologiaLogica\Servicios\ServicioInterfacesLogicas;
use App\Modulos\TopologiaLogica\Servicios\ServicioVlanPuerto;
use App\Modulos\TopologiaLogica\Solicitudes\GuardarInterfazLogicaSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Configuración de red de un dispositivo: interfaces, VLAN de sus puertos y direcciones IP (RF-23, RF-39, RF-40).
 */
class RedDispositivoControlador extends Controller
{
    public const RELACIONES = ['padre', 'agregacion', 'miembros', 'vlan', 'vlanAcceso', 'vlanNativa', 'vlansPermitidas', 'asignaciones.subred.vlan'];

    public function __construct(private ServicioInterfacesLogicas $logicas, private ServicioVlanPuerto $vlanPuerto, private ServicioDireccionesIp $ips) {}

    public function show(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('view', $dispositivo);

        return response()->json(['data' => $this->configuracion($request, $dispositivo)]);
    }

    public function crearInterfaz(GuardarInterfazLogicaSolicitud $solicitud, Dispositivo $dispositivo): JsonResponse
    {
        $this->logicas->guardar($dispositivo, $solicitud->validated());

        return response()->json(['data' => $this->configuracion($solicitud, $dispositivo)], 201);
    }

    public function editarInterfaz(GuardarInterfazLogicaSolicitud $solicitud, Dispositivo $dispositivo, int $interfaz): JsonResponse
    {
        $this->logicas->guardar($dispositivo, $solicitud->validated(), $this->logica($dispositivo, $interfaz));

        return response()->json(['data' => $this->configuracion($solicitud, $dispositivo)]);
    }

    public function eliminarInterfaz(Dispositivo $dispositivo, int $interfaz): Response
    {
        Gate::authorize('direccionar', $dispositivo);
        $this->logicas->eliminar($this->logica($dispositivo, $interfaz));

        return response()->noContent();
    }

    /** Marca o desmarca la interfaz de gestión, física o lógica (RF-23). */
    public function gestion(Request $request, Dispositivo $dispositivo, int $interfaz): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $datos = $request->validate(['es_gestion' => ['required', 'boolean']]);
        $this->logicas->marcarGestion($dispositivo, $dispositivo->interfaces()->findOrFail($interfaz), $datos['es_gestion']);

        return response()->json(['data' => $this->configuracion($request, $dispositivo)]);
    }

    /** Acceso con una VLAN o troncal con VLAN permitidas y nativa (RF-40, RN-29). */
    public function vlanPuerto(Request $request, Dispositivo $dispositivo, int $interfaz): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $datos = $request->validate([
            'modo_puerto' => ['nullable', 'in:acceso,troncal'],
            'vlan_acceso_id' => ['nullable', 'integer'],
            'vlan_nativa_id' => ['nullable', 'integer'],
            'vlans' => ['sometimes', 'array', 'max:4094'],
            'vlans.*' => ['integer'],
        ], ['modo_puerto.in' => 'El modo del puerto es acceso o troncal.']);
        $this->vlanPuerto->configurar($dispositivo->interfaces()->findOrFail($interfaz), $datos);

        return response()->json(['data' => $this->configuracion($request, $dispositivo)]);
    }

    /** Dirección IP estática, reservada o dinámica de una interfaz (RF-39). */
    public function crearIp(Request $request, Dispositivo $dispositivo, int $interfaz): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $this->ips->guardar($dispositivo->interfaces()->findOrFail($interfaz), $this->datosIp($request));

        return response()->json(['data' => $this->configuracion($request, $dispositivo)], 201);
    }

    public function editarIp(Request $request, Dispositivo $dispositivo, int $asignacion): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $ip = $this->asignacion($dispositivo, $asignacion);
        $this->ips->guardar($ip->interfaz, $this->datosIp($request), $ip);

        return response()->json(['data' => $this->configuracion($request, $dispositivo)]);
    }

    public function eliminarIp(Dispositivo $dispositivo, int $asignacion): Response
    {
        Gate::authorize('direccionar', $dispositivo);
        $this->asignacion($dispositivo, $asignacion)->delete();

        return response()->noContent();
    }

    private function datosIp(Request $request): array
    {
        return $request->validate([
            'subred_id' => ['required', 'integer', 'exists:subredes,id'],
            'modo' => ['required', 'in:'.implode(',', array_keys(AsignacionIp::MODOS))],
            'direccion' => ['nullable', 'required_unless:modo,dinamica', 'string', 'max:15'],
        ], [
            'subred_id.required' => 'Elija la subred.',
            'subred_id.exists' => 'La subred elegida no existe.',
            'modo.required' => 'Elija el modo: estática, reservada o dinámica.',
            'modo.in' => 'El modo es estática, reservada o dinámica.',
            'direccion.required_unless' => 'Ingrese la dirección IP; solo la dinámica va sin dirección.',
        ]);
    }

    private function asignacion(Dispositivo $dispositivo, int $id): AsignacionIp
    {
        return AsignacionIp::whereKey($id)->whereIn('interfaz_id', $dispositivo->interfaces()->select('id'))->firstOrFail();
    }

    private function logica(Dispositivo $dispositivo, int $id): Interfaz
    {
        return $dispositivo->interfaces()->where('clase', 'logica')->findOrFail($id);
    }

    /** Interfaces físicas por posición y luego las lógicas por nombre. */
    public function configuracion(Request $request, Dispositivo $dispositivo): array
    {
        $interfaces = $dispositivo->interfaces()->with(self::RELACIONES)
            ->orderByRaw("clase = 'logica'")->orderBy('posicion')->orderBy('nombre')->get();

        return [
            'dispositivo' => ['id' => $dispositivo->id, 'nombre' => $dispositivo->nombre, 'ambiente_id' => $dispositivo->ambiente_id],
            'puede_gestionar' => $request->user()->can('direccionar', $dispositivo),
            'interfaces' => InterfazRedRecurso::collection($interfaces)->toArray($request),
        ];
    }
}
