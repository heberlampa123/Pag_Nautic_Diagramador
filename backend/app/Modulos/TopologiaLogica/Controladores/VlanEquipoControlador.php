<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use App\Modulos\TopologiaLogica\Servicios\Ipv4;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedesVlan;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedIp;
use App\Modulos\TopologiaLogica\Servicios\ServicioVlanEquipo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * VLAN en uso: la de un equipo (con el plan de lo que cambia), la red de cada VLAN en un router y los equipos de una VLAN.
 */
class VlanEquipoControlador extends Controller
{
    public function __construct(private ServicioVlanEquipo $equipos, private ServicioRedesVlan $redes) {}

    /** Lo que cambiaría, sin guardar. Con «reparar», para que la VLAN actual llegue al router. */
    public function plan(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        $plan = $this->calcular($request, $dispositivo);

        return response()->json(['data' => ['cambios' => $plan['cambios'], 'avisos' => $plan['avisos']]]);
    }

    public function update(Request $request, Dispositivo $dispositivo, IpControlador $ip): JsonResponse
    {
        $this->equipos->aplicar($this->calcular($request, $dispositivo), $request->user());

        return $ip->show($request, $dispositivo);
    }

    /** @return array<string, mixed> */
    private function calcular(Request $request, Dispositivo $dispositivo): array
    {
        Gate::authorize('direccionar', $dispositivo);
        $datos = $request->validate([
            'reparar' => ['sometimes', 'boolean'],
            'vlan_id' => ['nullable', 'integer', 'exists:vlans,id'],
        ], ['vlan_id.exists' => 'La VLAN elegida no existe.']);

        return $request->boolean('reparar')
            ? $this->equipos->planReparar($dispositivo)
            : $this->equipos->plan($dispositivo, Vlan::find($datos['vlan_id'] ?? null));
    }

    public function guardarRed(Request $request, Dispositivo $dispositivo, Vlan $vlan, IpControlador $ip): JsonResponse
    {
        $this->router($dispositivo);
        $this->redes->guardar($dispositivo, $vlan, $request->validate(...IpControlador::reglasRed()));

        return $ip->show($request, $dispositivo);
    }

    public function sugerirRed(Dispositivo $dispositivo, Vlan $vlan): JsonResponse
    {
        $this->router($dispositivo);

        return response()->json(['data' => $this->redes->sugerir($dispositivo, $vlan)]);
    }

    public function eliminarRed(Dispositivo $dispositivo, Vlan $vlan): Response
    {
        $this->router($dispositivo);
        RedVlan::where('dispositivo_id', $dispositivo->id)->where('vlan_id', $vlan->id)->firstOrFail()->delete();

        return response()->noContent();
    }

    /** Redes de la VLAN y sus equipos con la IP que tienen, de los ambientes que el usuario ve. */
    public function equipos(Request $request, Vlan $vlan, ServicioRedIp $red, ServicioAccesoInfraestructura $acceso): JsonResponse
    {
        Gate::authorize('viewAny', Vlan::class);
        $estado = array_filter($red->calcular(), fn (array $e) => ($e['vlan']['id'] ?? null) === $vlan->id);
        $equipos = Dispositivo::whereIn('id', array_keys($estado))->with('ambiente.piso.edificio')->orderBy('nombre')->get()
            ->filter(fn (Dispositivo $d) => $acceso->puedeVer($request->user(), Ambiente::NIVEL, $d->ambiente_id));

        return response()->json(['data' => [
            'redes' => RedVlan::where('vlan_id', $vlan->id)->with('router')->orderBy('id')->get()->toBase()->map(fn (RedVlan $r) => [
                'router' => $r->router->nombre,
                'red' => Ipv4::aTexto(Ipv4::cidr("{$r->ip_lan}/{$r->prefijo_lan}")['red'])."/{$r->prefijo_lan}",
                'puerta_enlace' => $r->ip_lan,
                'dhcp' => $r->dhcp_activo ? "{$r->dhcp_inicio} – {$r->dhcp_fin}" : null,
            ])->values()->all(),
            'equipos' => $equipos->toBase()->map(fn (Dispositivo $d) => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'ip' => $estado[$d->id]['ip'],
                'origen' => $estado[$d->id]['origen'],
                'ubicacion' => "{$d->ambiente->piso->edificio->nombre} / {$d->ambiente->piso->nombre} / {$d->ambiente->nombre}",
            ])->values()->all(),
        ]]);
    }

    private function router(Dispositivo $dispositivo): void
    {
        Gate::authorize('direccionar', $dispositivo);
        if ($dispositivo->loadMissing('modelo.tipo')->modelo->tipo->icono !== 'router') {
            throw ValidationException::withMessages(['vlan' => 'Solo un router tiene la red de una VLAN.']);
        }
    }
}
