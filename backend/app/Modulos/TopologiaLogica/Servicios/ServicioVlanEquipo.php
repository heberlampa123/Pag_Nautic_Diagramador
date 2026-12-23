<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VLAN de un equipo final. La VLAN es del puerto del switch donde está conectado, no del equipo: aquí se elige desde el
 * equipo y se calcula todo lo que hace falta para que funcione: su puerto en acceso, los troncales hasta el router y la
 * red de la VLAN en él. Primero se muestra el plan; al aplicarlo cambia solo eso.
 */
class ServicioVlanEquipo
{
    public function __construct(private ServicioRedIp $red, private ServicioRedesVlan $redes, private ServicioVlanPuerto $puertos) {}

    /**
     * Plan para pasar el equipo a la VLAN, o a ninguna con null.
     *
     * @return array{vlan: ?Vlan, cambios: list<array<string, string>>, avisos: list<string>, puertos: array<int, array<string, mixed>>, red: ?array<string, mixed>}
     */
    public function plan(Dispositivo $equipo, ?Vlan $vlan): array
    {
        $propio = (int) substr($this->estado($equipo)['nodo'], 1);
        $capa = clone $this->red->capa();
        if ($this->emisorWifi($equipo, $propio)) {
            $this->rechazar('Está conectado por Wi-Fi: usa la VLAN de su red Wi-Fi. Cámbiela en el equipo que la emite.');
        }
        $puerto = $capa->accesoDe($propio)
            ?? $this->rechazar('La VLAN se asigna en un switch: este equipo no está conectado a uno ni a un puerto LAN de un router.');
        $datos = $capa->datos($puerto);
        $antes = $capa->config($puerto);
        $cambiados = [];
        if ($vlan === null || $vlan->numero === Capa2::PREDETERMINADA) {
            if ($antes['modo'] !== null) {
                $cambiados[$puerto] = ['modo_puerto' => null, 'texto' => 'queda sin VLAN'];
            }

            return $this->armar($cambiados, $capa, null, null, []);
        }
        if ($antes['modo'] !== 'acceso' || $antes['acceso'] !== $vlan->numero) {
            $capa->configurar($datos['config'], 'acceso', $vlan->numero);
            $cambiados[$puerto] = ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $vlan->id, 'texto' => "acceso a la VLAN {$vlan->numero} {$vlan->nombre}"];
        }

        return $this->camino($capa, $datos['dispositivo'], $vlan->numero, $vlan, $cambiados);
    }

    /** Plan para que la VLAN en la que ya está el equipo (también por Wi-Fi) llegue a un router. */
    public function planReparar(Dispositivo $equipo): array
    {
        $e = $this->estado($equipo);
        $capa = clone $this->red->capa();
        $propio = (int) substr($e['nodo'], 1);
        $vlan = $e['vlan'] ? Vlan::findOrFail($e['vlan']['id']) : null;
        if ($emisor = $this->emisorWifi($equipo, $propio)) {
            return $this->camino($capa, $emisor, $vlan?->numero ?? Capa2::PREDETERMINADA, $vlan, []);
        }
        $puerto = $capa->accesoDe($propio)
            ?? $this->rechazar('Este equipo no está conectado a un switch ni a un puerto LAN de un router.');

        return $this->camino($capa, $capa->datos($puerto)['dispositivo'], $capa->entrada($puerto, 0), $vlan, []);
    }

    /** Aplica el plan completo o nada. Quien lo aplica debe poder configurar cada equipo que cambia. */
    public function aplicar(array $plan, Usuario $autor): void
    {
        DB::transaction(function () use ($plan, $autor) {
            $puertos = Interfaz::with('dispositivo', 'vlansPermitidas')->whereIn('id', array_keys($plan['puertos']))->get()->keyBy('id');
            foreach ($plan['puertos'] as $id => $datos) {
                $this->autorizar($autor, $puertos[$id]->dispositivo);
                $this->puertos->configurar($puertos[$id], $datos['modo_puerto'] === 'troncal' ? $this->troncal($puertos[$id], $plan['vlan']) : $datos);
            }
            if ($plan['red']) {
                $router = Dispositivo::findOrFail($plan['red']['dispositivo_id']);
                $this->autorizar($autor, $router);
                $this->redes->guardar($router, $plan['vlan'], $plan['red']['datos']);
            }
        });
    }

    /** Desde el switch del equipo hasta el router que tiene la VLAN o, si ninguno la tiene, el de menos cambios. */
    private function camino(Capa2 $capa, int $desde, int $actual, ?Vlan $vlan, array $cambiados): array
    {
        $numero = $vlan?->numero ?? Capa2::PREDETERMINADA;
        $routers = ConfiguracionRouter::whereHas('router', fn ($q) => $q->vigentes()->whereNotNull('ambiente_id'))
            ->orderBy('dispositivo_id')->pluck('dispositivo_id')->all();
        $conRed = $vlan === null || $numero === Capa2::PREDETERMINADA ? $routers
            : RedVlan::whereIn('dispositivo_id', $routers)->whereHas('vlan', fn ($q) => $q->where('numero', $numero))->pluck('dispositivo_id')->all();
        $camino = $capa->camino($desde, $actual, $numero, $conRed);
        $red = null;
        if ($camino === null && $vlan !== null && $numero !== Capa2::PREDETERMINADA) {
            // Con la red en el router, sus puertos LAN ya la dejan pasar: se busca con esa condición.
            foreach ($routers as $r) {
                $conVlan = clone $capa;
                $conVlan->agregarPropia($r, $numero);
                $hasta = $conVlan->camino($desde, $actual, $numero, [$r]);
                if ($hasta && ($camino === null || count($hasta['reparar']) < count($camino['reparar']))) {
                    [$camino, $elegida] = [$hasta, $conVlan];
                }
            }
            if ($camino !== null) {
                $capa = $elegida;
                $router = Dispositivo::findOrFail($camino['router']);
                $red = ['dispositivo_id' => $router->id, 'nombre' => $router->nombre, 'datos' => $this->redes->sugerir($router, $vlan)];
            }
        }
        foreach ($camino['reparar'] ?? [] as $tramo) {
            foreach ($tramo as $puerto) {
                if ($capa->habilitar($puerto, $numero)) {
                    $cambiados[$puerto] = ['modo_puerto' => 'troncal', 'texto' => "troncal, deja pasar la VLAN {$numero}"];
                }
            }
        }

        return $this->armar($cambiados, $capa, $vlan, $red, $camino === null
            ? ['No hay un router con red local conectado a este switch: el equipo queda en la VLAN, pero no recibe IP automática.'] : []);
    }

    /** @param  array<int, array<string, mixed>>  $cambiados  puerto físico → configuración nueva */
    private function armar(array $cambiados, Capa2 $capa, ?Vlan $vlan, ?array $red, array $avisos): array
    {
        // Un puerto agregado se configura en su agregación, una sola vez.
        $porConfig = [];
        foreach ($cambiados as $puerto => $datos) {
            $porConfig[$capa->datos($puerto)['config']] = $datos;
        }
        $puertos = Interfaz::with('dispositivo')->whereIn('id', array_keys($porConfig))->get()->keyBy('id');
        $cambios = [];
        foreach ($porConfig as $id => $datos) {
            $cambios[] = ['equipo' => $puertos[$id]->dispositivo->nombre, 'detalle' => "{$puertos[$id]->nombre}: {$datos['texto']}"];
        }
        if ($red) {
            $d = $red['datos'];
            $cambios[] = ['equipo' => $red['nombre'], 'detalle' => "red nueva {$d['ip_lan']}/{$d['prefijo_lan']}, entrega de {$d['dhcp_inicio']} a {$d['dhcp_fin']}"];
        }

        return ['vlan' => $vlan, 'cambios' => $cambios, 'avisos' => $avisos, 'puertos' => $porConfig, 'red' => $red];
    }

    /** El puerto pasa a troncal con la VLAN, sin cortar lo que ya pasaba. */
    private function troncal(Interfaz $puerto, ?Vlan $vlan): array
    {
        $vlan ??= $this->vlanUno($puerto->vlanNativa?->dominio_direccionamiento_id);
        $nativa = match ($puerto->modo_puerto) {
            'acceso' => $puerto->vlan_acceso_id,
            'troncal' => $puerto->vlan_nativa_id,
            default => null,
        } ?? $this->vlanUno($vlan->dominio_direccionamiento_id)->id;
        $permitidas = match ($puerto->modo_puerto) {
            'troncal' => $puerto->vlansPermitidas->toBase()->pluck('id'),
            'acceso' => collect(),
            // Un router o AP sin configurar ya dejaba pasar las VLAN de sus redes.
            default => $this->propias($puerto->dispositivo_id),
        };

        return ['modo_puerto' => 'troncal', 'vlan_nativa_id' => $nativa, 'vlans' => $permitidas->push($vlan->id)->unique()->values()->all()];
    }

    /** @return Collection<int, int> */
    private function propias(int $dispositivo): Collection
    {
        return DB::table('redes_vlan')->where('dispositivo_id', $dispositivo)->pluck('vlan_id')
            ->merge(DB::table('redes_inalambricas')->where('dispositivo_id', $dispositivo)->where('activa', true)->whereNotNull('vlan_id')->pluck('vlan_id'));
    }

    /** La VLAN 1 existe en todo switch; se registra en el dominio la primera vez que hace falta. */
    private function vlanUno(?int $dominio): Vlan
    {
        return Vlan::firstOrCreate(
            ['dominio_direccionamiento_id' => $dominio ?? DominioDireccionamiento::where('por_defecto', true)->value('id'), 'numero' => Capa2::PREDETERMINADA],
            ['nombre' => 'Predeterminada', 'color' => '#94a3b8'],
        );
    }

    /** @return array<string, mixed> */
    private function estado(Dispositivo $equipo): array
    {
        $e = $this->red->calcular()[$equipo->id] ?? null;
        if ($e === null || $e['clase'] !== 'cliente') {
            $this->rechazar('La VLAN se elige en los equipos finales; en un switch, router o access point se configura por puerto.');
        }

        return $e['nodo'] !== null ? $e : $this->rechazar('Conecte primero el equipo a un switch: la VLAN es del puerto donde está conectado.');
    }

    /** Router o AP al que está conectado por Wi-Fi, si esa es la conexión en uso. */
    private function emisorWifi(Dispositivo $equipo, int $interfaz): ?int
    {
        return DB::table('asociaciones_inalambricas as a')->join('redes_inalambricas as r', 'r.id', '=', 'a.red_inalambrica_id')
            ->where('a.dispositivo_id', $equipo->id)->where('a.interfaz_id', $interfaz)->value('r.dispositivo_id');
    }

    private function autorizar(Usuario $autor, Dispositivo $equipo): void
    {
        if (! $autor->can('direccionar', $equipo)) {
            throw new AuthorizationException("No puede configurar {$equipo->nombre}: está fuera de su ámbito.");
        }
    }

    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['vlan_id' => $mensaje]);
    }
}
