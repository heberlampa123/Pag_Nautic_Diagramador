<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\Mac;
use App\Modulos\Dispositivos\Servicios\ServicioDispositivos;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\ConcesionDhcp;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Recursos\InterfazRedRecurso;
use App\Modulos\TopologiaLogica\Servicios\Ipv4;
use App\Modulos\TopologiaLogica\Servicios\Ipv6;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedesVlan;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedIp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Configuración IP de un equipo (DHCP o estática, IP de fábrica) y, en un router, su red LAN, su DHCP,
 * su puerto WAN y su salida a internet. La IP que resulta la calcula ServicioRedIp según lo cableado.
 */
class IpControlador extends Controller
{
    public function __construct(private ServicioRedIp $red) {}

    public function show(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('view', $dispositivo);
        $dispositivo->loadMissing('modelo.tipo');
        $tipo = $dispositivo->modelo->tipo;
        if ($tipo->es_pasivo || $tipo->es_rack) {
            return response()->json(['data' => null]);
        }
        $estado = $this->red->calcular();
        $e = $estado[$dispositivo->id] ?? null;
        $nombres = fn (array $ids) => Dispositivo::whereIn('id', $ids)->pluck('nombre', 'id');
        $servidor = $e['servidor_id'] ?? null;

        return response()->json(['data' => [
            'clase' => $e['clase'] ?? ($tipo->icono === 'router' ? 'router' : 'cliente'),
            'instalado' => $e !== null,
            'conectado' => ($e['nodo'] ?? null) !== null,
            'modo' => $dispositivo->modo_ip,
            'ip' => $e['ip'] ?? null,
            'prefijo' => $e['prefijo'] ?? null,
            'mascara' => isset($e['prefijo']) ? Ipv4::mascara($e['prefijo']) : null,
            'puerta_enlace' => $e['puerta_enlace'] ?? null,
            'dns' => $e['dns'] ?? null,
            'origen' => $e['origen'] ?? 'sin_conexion',
            'servidor' => $servidor ? ['id' => $servidor, 'nombre' => $nombres([$servidor])[$servidor]] : null,
            'internet' => $e['internet'] ?? false,
            // La del puerto del switch donde está conectado o, por Wi-Fi, la de su red.
            'vlan' => $e['vlan'] ?? null,
            'vlan_cortada' => $e['vlan_cortada'] ?? false,
            'por_wifi' => $e['por_wifi'] ?? false,
            'conectado_a' => $this->conectadoA($e['acceso'] ?? null),
            'alertas' => array_values(array_unique($e['alertas'] ?? [])),
            'configuracion' => [
                'modo' => $dispositivo->modo_ip,
                'ip' => $dispositivo->direccion_ip,
                'prefijo' => $dispositivo->prefijo_ip,
                'puerta_enlace' => $dispositivo->puerta_enlace_ip,
                'dns' => $dispositivo->dns_ip,
                'ip_fabrica' => $dispositivo->ip_fabrica,
            ],
            // Sin instalar no hay puerto en uso: se muestra la del equipo.
            'mac' => ($mac = $e === null ? $dispositivo->direccion_mac : $e['mac']) ? Str::upper($mac) : null,
            'mac_origen' => $e === null ? ($mac ? 'equipo' : null) : $e['mac_origen'],
            'mac_puerto' => isset($e['mac_puerto']) ? ['id' => $e['mac_puerto']->id, 'nombre' => $e['mac_puerto']->nombre] : null,
            'puede_anotar_mac' => $request->user()->can('anotarMac', $dispositivo),
            'ipv6' => $this->ipv6($dispositivo, $e['ipv6'] ?? null),
            'router' => $tipo->icono === 'router' ? $this->router($dispositivo, $nombres) : null,
            'puede_configurar' => $request->user()->can('direccionar', $dispositivo),
        ]]);
    }

    /** Puerto de switch, AP o router al que llega su cable. @return array{equipo: string, puerto: string}|null */
    private function conectadoA(?int $puerto): ?array
    {
        $i = $puerto ? Interfaz::with('dispositivo.modelo.tipo')->find($puerto) : null;

        return $i ? ['equipo' => $i->dispositivo->nombre, 'tipo' => $i->dispositivo->modelo->tipo->icono, 'puerto' => $i->nombre] : null;
    }

    public function update(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $datos = $request->validate([
            'modo' => ['required', Rule::in(['dhcp', 'estatica'])],
            'ip' => ['nullable', 'required_if:modo,estatica', 'ipv4'],
            'prefijo' => ['nullable', 'integer', 'between:1,32'],
            'puerta_enlace' => ['nullable', 'ipv4'],
            'dns' => ['nullable', 'ipv4'],
            'ip_fabrica' => ['nullable', 'ipv4'],
            // La reserva era para este equipo: se ocupa y deja de estar reservada.
            'usar_reserva' => ['sometimes', 'boolean'],
        ], ['ip.required_if' => 'Con IP estática escriba la IP.', '*.ipv4' => 'Escriba una IP válida (por ejemplo 192.168.1.20).']);
        $estatica = $datos['modo'] === 'estatica';
        if ($estatica) {
            self::noEsRedNiDifusion('ip', $datos['ip'], $datos['prefijo'] ?? 24);
        }
        DB::transaction(function () use ($dispositivo, $datos, $estatica) {
            if ($estatica) {
                $this->noEstaEnUso('ip', $dispositivo, $datos['ip']);
                $reserva = AsignacionIp::reservaDe($datos['ip']);
                if ($reserva && ! ($datos['usar_reserva'] ?? false)) {
                    throw ValidationException::withMessages(['ip' => "La IP {$datos['ip']} está reservada: {$reserva->motivo}.", 'reserva' => $reserva->motivo]);
                }
                $reserva?->delete();
            }
            $dispositivo->forceFill([
                'modo_ip' => $datos['modo'],
                'direccion_ip' => $estatica ? $datos['ip'] : null,
                'prefijo_ip' => $estatica ? ($datos['prefijo'] ?? 24) : null,
                'puerta_enlace_ip' => $estatica ? ($datos['puerta_enlace'] ?? null) : null,
                'dns_ip' => $estatica ? ($datos['dns'] ?? null) : null,
                'ip_fabrica' => $datos['ip_fabrica'] ?? null,
            ])->save();
        });

        return $this->show($request, $dispositivo);
    }

    /** Anota o corrige la MAC de un puerto desde la red del equipo. */
    public function anotarMac(Request $request, Dispositivo $dispositivo, ServicioDispositivos $dispositivos): JsonResponse
    {
        Gate::authorize('anotarMac', $dispositivo);
        $request->merge(['direccion_mac' => Mac::normalizar($request->string('direccion_mac')->value()) ?? $request->input('direccion_mac')]);
        $datos = $request->validate([
            'interfaz_id' => ['required', 'integer'],
            'direccion_mac' => ['required', 'string', Mac::FORMATO],
        ], ['direccion_mac.*' => 'Ingrese una MAC válida, por ejemplo AA:BB:CC:DD:EE:FF.']);
        $dispositivos->anotarMac($dispositivo, $dispositivo->interfaces()->where('clase', 'fisica')->findOrFail($datos['interfaz_id']), $datos['direccion_mac']);

        return $this->show($request, $dispositivo);
    }

    public function updateIpv6(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $datos = $request->validate([
            'modo' => ['required', Rule::in(['ninguna', 'auto', 'manual'])],
            'ip' => ['nullable', 'required_if:modo,manual', 'ipv6'],
            'prefijo' => ['nullable', 'integer', 'between:1,128'],
            'puerta_enlace' => ['nullable', 'ipv6'],
        ], [
            'ip.required_if' => 'Escriba la IPv6.', '*.ipv6' => 'Escriba una IPv6 válida (por ejemplo 2001:db8:10::20).',
            'prefijo.*' => 'El prefijo va de 1 a 128.',
        ]);
        $manual = $datos['modo'] === 'manual';
        $ip = $manual ? Ipv6::normalizar($datos['ip']) : null;
        $prefijo = $datos['prefijo'] ?? Ipv6::PREFIJO_LAN;
        if ($manual) {
            self::ipv6Asignable('ip', $ip);
            if ($prefijo < 127 && Ipv6::red(Ipv6::aBytes($ip), $prefijo) === Ipv6::aBytes($ip)) {
                throw ValidationException::withMessages(['ip' => 'Esa es la dirección de la red: no se asigna a un equipo.']);
            }
        }
        DB::transaction(function () use ($dispositivo, $datos, $manual, $ip, $prefijo) {
            if ($manual && $nombre = $this->red->quienUsaIpv6($dispositivo, $ip)) {
                throw ValidationException::withMessages(['ip' => "La IPv6 {$ip} ya la usa {$nombre} en esta red. Escriba otra."]);
            }
            $dispositivo->forceFill([
                'modo_ipv6' => $datos['modo'],
                'direccion_ipv6' => $ip,
                'prefijo_ipv6' => $manual ? $prefijo : null,
                'puerta_enlace_ipv6' => $manual && ($datos['puerta_enlace'] ?? null) ? Ipv6::normalizar($datos['puerta_enlace']) : null,
            ])->save();
        });

        return $this->show($request, $dispositivo);
    }

    /** Red IPv6 que anuncia el router a sus equipos, siempre /64; vacía la quita. */
    public function guardarRouterIpv6(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $config = ConfiguracionRouter::firstWhere('dispositivo_id', $dispositivo->id);
        if ($config === null) {
            throw ValidationException::withMessages(['red' => 'Configure primero la red local del router.']);
        }
        $texto = trim((string) $request->validate(['red' => ['nullable', 'string', 'max:50']])['red']);
        $red = null;
        if ($texto !== '') {
            [$ip, $prefijo] = [...explode('/', $texto, 2), (string) Ipv6::PREFIJO_LAN];
            if (Ipv6::aBytes($ip) === null) {
                throw ValidationException::withMessages(['red' => 'Escriba una red IPv6 válida (por ejemplo 2001:db8:10::/64).']);
            }
            if ($prefijo !== (string) Ipv6::PREFIJO_LAN) {
                throw ValidationException::withMessages(['red' => 'La red local IPv6 debe ser /64.']);
            }
            self::ipv6Asignable('red', $ip);
            $red = inet_ntop(Ipv6::red(Ipv6::aBytes($ip), Ipv6::PREFIJO_LAN));
            $otro = ConfiguracionRouter::where('red_ipv6', $red)->whereKeyNot($config->id)->with('router')->first();
            if ($otro) {
                throw ValidationException::withMessages(['red' => "La red {$red}/64 ya la usa {$otro->router->nombre}."]);
            }
        }
        $config->update(['red_ipv6' => $red]);

        return $this->show($request, $dispositivo);
    }

    /** @return array<string, mixed> */
    private function ipv6(Dispositivo $dispositivo, ?array $e): array
    {
        return [
            'modo' => $dispositivo->modo_ipv6 ?? 'ninguna',
            'ip' => $e['ip'] ?? $dispositivo->direccion_ipv6,
            'prefijo' => $e['prefijo'] ?? $dispositivo->prefijo_ipv6,
            'puerta_enlace' => $e['puerta_enlace'] ?? $dispositivo->puerta_enlace_ipv6,
            'red' => $e['red'] ?? null,
            'origen' => $e['origen'] ?? 'sin_conexion',
            'router' => isset($e['router_id']) ? Dispositivo::whereKey($e['router_id'])->value('nombre') : null,
            'alertas' => $e['alertas'] ?? [],
        ];
    }

    private function router(Dispositivo $dispositivo, \Closure $nombres): array
    {
        $config = ConfiguracionRouter::firstWhere('dispositivo_id', $dispositivo->id);
        $interfaces = $dispositivo->interfaces()->where('clase', 'fisica')->orderBy('posicion')->orderBy('id')->get(['id', 'nombre', 'posicion']);
        $concesiones = ConcesionDhcp::where('servidor_id', $dispositivo->id)->orderBy('id')->get();
        $clientes = $nombres($concesiones->pluck('dispositivo_id')->all());

        return [
            'configurado' => $config !== null,
            'interfaces' => $interfaces->map(fn (Interfaz $i) => ['id' => $i->id, 'nombre' => $i->nombre])->all(),
            'interfaz_wan_id' => ServicioRedIp::interfazWan($interfaces, $config)?->id,
            'ip_lan' => $config?->ip_lan,
            'prefijo_lan' => $config?->prefijo_lan,
            'dhcp_activo' => $config?->dhcp_activo ?? false,
            'dhcp_inicio' => $config?->dhcp_inicio,
            'dhcp_fin' => $config?->dhcp_fin,
            'dns' => $config?->dns,
            'salida_internet' => $config?->salida_internet ?? false,
            'red_ipv6' => $config?->red_ipv6,
            'ipv6_lan' => $config?->red_ipv6 ? Ipv6::delRouter($config->red_ipv6) : null,
            'redes_vlan' => RedVlan::with('vlan')->where('dispositivo_id', $dispositivo->id)->get()->toBase()->sortBy('vlan.numero')->map(fn (RedVlan $r) => [
                'vlan' => InterfazRedRecurso::vlan($r->vlan),
                ...$r->only(['ip_lan', 'prefijo_lan', 'dhcp_activo', 'dhcp_inicio', 'dhcp_fin', 'dns']),
            ])->values()->all(),
            'sugerencia' => $config ? null : self::sugerencia(),
            'concesiones' => $concesiones->map(fn (ConcesionDhcp $c) => ['dispositivo_id' => $c->dispositivo_id, 'dispositivo' => $clientes[$c->dispositivo_id] ?? '', 'ip' => $c->direccion])
                ->sortBy(fn ($c) => Ipv4::aEntero($c['ip']))->values()->all(),
        ];
    }

    public function guardarRouter(Request $request, Dispositivo $dispositivo, ServicioRedesVlan $redes): JsonResponse
    {
        Gate::authorize('direccionar', $dispositivo);
        $dispositivo->loadMissing('modelo.tipo');
        abort_unless($dispositivo->modelo->tipo->icono === 'router', 422, 'Solo un router tiene red LAN y DHCP.');
        [$reglas, $mensajes] = self::reglasRed();
        $datos = $request->validate($reglas + [
            'interfaz_wan_id' => ['nullable', 'integer', Rule::exists('interfaces', 'id')->where('dispositivo_id', $dispositivo->id)],
            'salida_internet' => ['required', 'boolean'],
        ], $mensajes + ['interfaz_wan_id.exists' => 'Ese puerto no es de este router.']);
        $redes->guardarLocal($dispositivo, $datos);

        return $this->show($request, $dispositivo);
    }

    /**
     * Campos de una red del router, la local o la de una VLAN, y sus mensajes.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function reglasRed(): array
    {
        return [[
            'ip_lan' => ['required', 'ipv4'],
            'prefijo_lan' => ['required', 'integer', 'between:8,30'],
            'dhcp_activo' => ['required', 'boolean'],
            'dhcp_inicio' => ['nullable', 'required_if:dhcp_activo,true', 'ipv4'],
            'dhcp_fin' => ['nullable', 'required_if:dhcp_activo,true', 'ipv4'],
            'dns' => ['nullable', 'ipv4'],
        ], [
            'dhcp_inicio.required_if' => 'Con DHCP activo indique el rango.',
            'dhcp_fin.required_if' => 'Con DHCP activo indique el rango.',
            '*.ipv4' => 'Escriba una IP válida (por ejemplo 192.168.1.1).',
        ]];
    }

    /**
     * Valores listos para activar el DHCP con un clic: la primera red 192.168.N.0/24 que ningún router usa,
     * el router en .1, el rango .100–.200 y el DNS en el propio router.
     *
     * @return array<string, mixed>
     */
    public static function sugerencia(): array
    {
        $usadas = ConfiguracionRouter::pluck('ip_lan')->map(fn ($ip) => explode('.', $ip)[2] ?? null)->filter()->flip();
        $n = 1;
        while ($n < 254 && $usadas->has((string) $n)) {
            $n++;
        }

        return [
            'ip_lan' => "192.168.{$n}.1", 'prefijo_lan' => 24, 'dhcp_activo' => true,
            'dhcp_inicio' => "192.168.{$n}.100", 'dhcp_fin' => "192.168.{$n}.200", 'dns' => null, 'salida_internet' => false,
        ];
    }

    /** En una red no hay dos equipos con la misma IP, sea manual, de DHCP o del router. */
    private function noEstaEnUso(string $campo, Dispositivo $dispositivo, string $ip): void
    {
        if ($nombre = $this->red->quienUsa($dispositivo, $ip)) {
            throw ValidationException::withMessages([$campo => "La IP {$ip} ya la usa {$nombre} en esta red. Escriba otra."]);
        }
    }

    private static function ipv6Asignable(string $campo, string $ip): void
    {
        if (! Ipv6::esAsignable($ip)) {
            throw ValidationException::withMessages([$campo => 'Use una IPv6 global (empieza con 2 o 3) o privada (empieza con fc o fd).']);
        }
    }

    private static function noEsRedNiDifusion(string $campo, string $ip, int $prefijo): void
    {
        $red = Ipv4::cidr("{$ip}/{$prefijo}");
        if ($red && $prefijo < 31 && ($red['ip'] === $red['red'] || $red['ip'] === $red['difusion'])) {
            throw ValidationException::withMessages([$campo => 'Esa es la dirección de red o de difusión: no se asigna a un equipo.']);
        }
    }
}
