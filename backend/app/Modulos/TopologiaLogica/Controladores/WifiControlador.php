<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\RedInalambrica;
use App\Modulos\TopologiaLogica\Servicios\ServicioWifi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Wi-Fi de un equipo: el router o AP configura sus redes y los clientes se conectan con la clave.
 * Configurar y conectar es de quien cablea (encargado de red); los demás solo lo ven.
 */
class WifiControlador extends Controller
{
    public function __construct(private ServicioWifi $servicio) {}

    public function show(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('view', $dispositivo);

        return response()->json(['data' => $this->servicio->estado($dispositivo) + [
            'puede_configurar' => $request->user()->can('conectar', $dispositivo),
        ]]);
    }

    public function crearRed(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('conectar', $dispositivo);
        $this->servicio->crearRed($dispositivo, $this->validarRed($request));

        return $this->show($request, $dispositivo)->setStatusCode(201);
    }

    public function editarRed(Request $request, RedInalambrica $red): JsonResponse
    {
        Gate::authorize('conectar', $red->emisor);
        $this->servicio->actualizarRed($red, $this->validarRed($request));

        return $this->show($request, $red->emisor);
    }

    public function eliminarRed(RedInalambrica $red): Response
    {
        Gate::authorize('conectar', $red->emisor);
        $red->delete();

        return response()->noContent();
    }

    /** La clave de una red protegida, para quien la configura. */
    public function clave(RedInalambrica $red): JsonResponse
    {
        Gate::authorize('conectar', $red->emisor);

        return response()->json(['data' => ['clave' => $red->clave]]);
    }

    public function conectar(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('conectar', $dispositivo);
        $datos = $request->validate([
            'red_id' => ['required', 'integer', 'exists:redes_inalambricas,id'],
            'clave' => ['nullable', 'string', 'max:63'],
        ]);
        $this->servicio->conectar($dispositivo, RedInalambrica::findOrFail($datos['red_id']), $datos['clave'] ?? null, $request->user());

        return $this->show($request, $dispositivo);
    }

    public function desconectar(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('conectar', $dispositivo);
        $this->servicio->desconectar($dispositivo);

        return $this->show($request, $dispositivo);
    }

    /** @return array<string, mixed> */
    private function validarRed(Request $request): array
    {
        return $request->validate([
            'ssid' => ['required', 'string', 'max:32'],
            'seguridad' => ['required', Rule::in(['abierta', 'wpa2', 'wpa3'])],
            // WPA pide entre 8 y 63 caracteres.
            'clave' => ['nullable', 'string', 'min:8', 'max:63'],
            'banda' => ['required', Rule::in(['2.4', '5'])],
            'canal' => ['nullable', 'integer', 'between:1,165'],
            'vlan_id' => ['nullable', 'integer', 'exists:vlans,id'],
            'activa' => ['boolean'],
        ]);
    }
}
