<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\ConcesionDhcp;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use App\Modulos\TopologiaLogica\Recursos\InterfazRedRecurso;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * IP como en una red real. Se arma la red de capa 2 con lo cableado: cables (los pasivos dejan pasar la señal
 * por el mismo puerto), switches y AP (unen todos sus puertos y a sus clientes Wi-Fi) y los puertos LAN de cada
 * router (su switch interno). El puerto WAN del router queda aparte: ahí termina la red local.
 *
 * Las VLAN separan la red (Capa2): cada switch, AP y router tiene un nodo por VLAN («d5», la 1; «d5#30», la 30) y cada
 * puerto une el cable con el de la suya. Un router entrega IP en su red local («5») y en la de cada VLAN («5#30»).
 *
 * Cada equipo en DHCP toma IP del router con DHCP de su red (el más cercano si hay dos, con alerta); sin servidor,
 * una PC o laptop se autoasigna 169.254.x.x (APIPA) y un AP o switch usa su IP de fábrica. Las IP entregadas se
 * guardan como concesiones y se conservan mientras el equipo siga en la misma red.
 */
class ServicioRedIp
{
    /** Unen todos sus puertos (y el AP a sus clientes Wi-Fi). */
    private const PUENTES = ['switch', 'access_point'];

    /** @var array<string, list<string>> */
    private array $adyacencia = [];

    /** @var array<string, int> nodo → número de red (componente) */
    private array $red = [];

    private Capa2 $capa;

    /** @var array<int, int> número → id de las VLAN que usan los puertos, routers y redes Wi-Fi */
    private array $idVlan = [];

    /** Switches, AP y routers con la VLAN de cada puerto, del último cálculo. */
    public function capa(): Capa2
    {
        return $this->capa;
    }

    public function __construct(private ServicioWifi $wifi, private ServicioIpv6 $ipv6) {}

    /**
     * Estado IP de todos los equipos instalados; actualiza las concesiones DHCP.
     *
     * @return array<int, array<string, mixed>>
     */
    public function calcular(): array
    {
        return DB::transaction(function () {
            // Un cálculo a la vez: dos pedidos simultáneos no deben entregar la misma IP.
            DB::select('SELECT pg_advisory_xact_lock(48049)');

            return $this->resolver();
        });
    }

    /**
     * Nombre del equipo que ya usa la IP en la misma red, o null si está libre. Con $lan se busca en la red local
     * del router, o en la de su VLAN $vlan; ahí no cuentan las IP entregadas por DHCP, que se vuelven a repartir.
     */
    public function quienUsa(Dispositivo $dispositivo, string $ip, bool $lan = false, ?int $vlan = null): ?string
    {
        $estado = $this->calcular();
        $red = $lan ? ($this->red['l'.self::clave($dispositivo->id, $vlan ?? Capa2::PREDETERMINADA)] ?? null) : ($estado[$dispositivo->id]['red'] ?? null);
        if ($red === null) {
            return null;
        }
        $buscada = Ipv4::aEntero($ip);
        $usa = collect($estado)->search(fn (array $e, int $id) => $id !== $dispositivo->id && $e['red'] === $red && $e['ip']
            && $e['origen'] !== 'apipa' && ! ($lan && $e['origen'] === 'dhcp') && Ipv4::aEntero($e['ip']) === $buscada);
        if ($usa === false) {
            $usa = $this->locales()->filter(fn (ConfiguracionRouter|RedVlan $c) => $c->dispositivo_id !== $dispositivo->id)
                ->first(fn (ConfiguracionRouter|RedVlan $c, int|string $k) => ($this->red["l{$k}"] ?? null) === $red && Ipv4::aEntero($c->ip_lan) === $buscada)
                ?->dispositivo_id;
        }

        return $usa ? Dispositivo::whereKey($usa)->value('nombre') : null;
    }

    /** Como quienUsa, para la IPv6 de un equipo. */
    public function quienUsaIpv6(Dispositivo $dispositivo, string $ip): ?string
    {
        $estado = $this->calcular();
        $red = $estado[$dispositivo->id]['red'] ?? null;
        if ($red === null) {
            return null;
        }
        $usa = collect($estado)->search(fn (array $e, int $id) => $id !== $dispositivo->id && $e['red'] === $red && $e['ipv6']['ip'] === $ip);
        if ($usa === false) {
            $usa = ConfiguracionRouter::whereNotNull('red_ipv6')->where('dispositivo_id', '!=', $dispositivo->id)->get()
                ->first(fn (ConfiguracionRouter $c) => ($this->red["l{$c->dispositivo_id}"] ?? null) === $red && Ipv6::delRouter($c->red_ipv6) === $ip)
                ?->dispositivo_id;
        }

        return $usa ? Dispositivo::whereKey($usa)->value('nombre') : null;
    }

    /**
     * Direcciones usadas en la red local de cada router y en la de cada VLAN, para el reporte.
     *
     * @return list<array<string, mixed>>
     */
    public function usoDeRedes(): array
    {
        $estado = $this->calcular();
        $nombres = Dispositivo::whereKey(array_keys($estado))->pluck('nombre', 'id');
        $equipo = fn (int $id) => ['id' => $id, 'nombre' => $nombres[$id]];
        $reservas = AsignacionIp::reservas()->get();

        return $this->locales()->filter(fn (ConfiguracionRouter|RedVlan $c) => isset($estado[$c->dispositivo_id]))
            ->map(function (ConfiguracionRouter|RedVlan $c, int|string $k) use ($estado, $equipo, $reservas) {
                $direcciones = [Ipv4::aEntero($c->ip_lan) => ['ip' => $c->ip_lan, 'origen' => 'router', 'dispositivo' => $equipo($c->dispositivo_id)]];
                foreach ($estado as $id => $e) {
                    $ip = Ipv4::aEntero($e['ip']);
                    if ($e['red'] === $this->red["l{$k}"] && $this->enRed($ip, $c)) {
                        $direcciones[$ip] ??= ['ip' => $e['ip'], 'origen' => $e['origen'], 'dispositivo' => $equipo($id)];
                    }
                }
                foreach ($reservas as $r) {
                    $ip = Ipv4::aEntero($r->direccion);
                    if ($this->enRed($ip, $c)) {
                        $direcciones[$ip] ??= ['ip' => $r->direccion, 'origen' => 'reservada', 'dispositivo' => null, 'motivo' => $r->motivo];
                    }
                }
                ksort($direcciones);
                $rango = $c->dhcp_activo ? $this->rango($c) : null;

                return [
                    'id' => (string) $k,
                    'red' => $this->textoRed($c),
                    'puerta_enlace' => $c->ip_lan,
                    'router' => $equipo($c->dispositivo_id),
                    'vlan' => $c instanceof RedVlan ? $c->vlan->only('numero', 'nombre', 'color') : null,
                    'dhcp' => $rango ? ['inicio' => $c->dhcp_inicio, 'fin' => $c->dhcp_fin] : null,
                    'capacidad' => Ipv4::cantidadAsignable(Ipv4::cidr("{$c->ip_lan}/{$c->prefijo_lan}")),
                    'usadas' => count($direcciones),
                    'direcciones' => array_values($direcciones),
                ];
            })
            ->sortBy([['router.nombre', 'asc'], ['vlan.numero', 'asc']])->values()->all();
    }

    /** Número de la red a la que pertenece un nodo del último cálculo; dos nodos con el mismo están unidos. */
    public function redDe(string $nodo): ?int
    {
        return $this->red[$nodo] ?? null;
    }

    /**
     * Camino más corto entre dos nodos de una misma red del último cálculo.
     *
     * @param  list<int>  $evitar  equipos por los que no se puede pasar
     * @return list<string> vacío si no están unidos
     */
    public function camino(string $desde, string $hasta, array $evitar = []): array
    {
        $previo = [$desde => null];
        $cola = [$desde];
        for ($k = 0; $k < count($cola) && ! array_key_exists($hasta, $previo); $k++) {
            foreach ($this->adyacencia[$cola[$k]] ?? [] as $vecino) {
                if (! array_key_exists($vecino, $previo) && ($evitar === [] || ! in_array($this->equipoDe($vecino), $evitar, true))) {
                    $previo[$vecino] = $cola[$k];
                    $cola[] = $vecino;
                }
            }
        }
        $camino = [];
        for ($x = array_key_exists($hasta, $previo) ? $hasta : null; $x !== null; $x = $previo[$x]) {
            array_unshift($camino, $x);
        }

        return $camino;
    }

    /** Equipo al que pertenece un nodo: «i» es un puerto; las demás letras llevan el id del equipo. */
    public function equipoDe(string $nodo): ?int
    {
        $numero = (int) substr($nodo, 1);

        return $nodo[0] === 'i' ? ($this->capa->datos($numero)['dispositivo'] ?? null) : $numero;
    }

    /**
     * Switch, AP o router por el que un nodo entra a la red, y en qué VLAN.
     *
     * @return array{0: int, 1: int}|null
     */
    public function entradaDe(string $nodo): ?array
    {
        if ($nodo[0] === 'i') {
            $acceso = $this->capa->accesoDe((int) substr($nodo, 1));
            if ($acceso !== null) {
                return [$this->capa->datos($acceso)['dispositivo'], $this->capa->entrada($acceso, 0) ?? Capa2::PREDETERMINADA];
            }
            // Por Wi-Fi: unido directamente a su emisor.
            $nodo = collect($this->adyacencia[$nodo] ?? [])->first(fn (string $vecino) => $vecino[0] !== 'i');
        }
        if ($nodo === null) {
            return null;
        }
        $partes = explode('#', substr($nodo, 1));

        return [(int) $partes[0], (int) ($partes[1] ?? Capa2::PREDETERMINADA)];
    }

    /**
     * Redes de los routers: la local, con el id del router como clave, y la de cada VLAN («5#30»).
     *
     * @return Collection<int|string, ConfiguracionRouter|RedVlan>
     */
    public function locales(): Collection
    {
        return collect(ConfiguracionRouter::orderBy('dispositivo_id')->get()->keyBy('dispositivo_id')->all() + RedVlan::with('vlan')->orderBy('id')->get()
            ->keyBy(fn (RedVlan $r) => self::clave($r->dispositivo_id, $r->vlan->numero))->all());
    }

    public static function clave(int $dispositivo, int $numero): int|string
    {
        return $numero === Capa2::PREDETERMINADA ? $dispositivo : "{$dispositivo}#{$numero}";
    }

    /** Puerto WAN del router: el elegido o, si no, el primero. */
    public static function interfazWan(Collection $interfaces, ?ConfiguracionRouter $config): ?object
    {
        return $interfaces->firstWhere('id', $config?->interfaz_wan_id) ?? $interfaces->first();
    }

    /**
     * Función de cada puerto físico: en un router, «wan» (hacia internet u otro
     * router) y «lan» (sus equipos); en los demás equipos, ninguna.
     *
     * @return array<int, 'wan'|'lan'> id de la interfaz → función
     */
    public static function funcionesPuertos(Dispositivo $dispositivo): array
    {
        $dispositivo->loadMissing('modelo.tipo');
        if ($dispositivo->modelo->tipo->icono !== 'router') {
            return [];
        }
        $interfaces = $dispositivo->interfaces()->where('clase', 'fisica')->orderBy('posicion')->orderBy('id')->get(['id']);
        $wan = self::interfazWan($interfaces, ConfiguracionRouter::firstWhere('dispositivo_id', $dispositivo->id));

        return $interfaces->mapWithKeys(fn (Interfaz $i) => [$i->id => $i->id === $wan?->id ? 'wan' : 'lan'])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function resolver(): array
    {
        $this->adyacencia = [];
        $this->red = [];
        $dispositivos = Dispositivo::vigentes()->whereNotNull('ambiente_id')->with('modelo.tipo')->orderBy('id')->get()->keyBy('id');
        // Filas simples, sin modelos: son miles de puertos y de extremos de cable.
        $interfaces = DB::table('interfaces')->where('clase', 'fisica')->whereIn('dispositivo_id', $dispositivos->keys())
            ->orderBy('posicion')->orderBy('id')->get(['id', 'dispositivo_id', 'nombre', 'medio', 'habilitada', 'direccion_mac', 'agregacion_id'])
            ->groupBy('dispositivo_id');
        $configs = $this->locales()->filter(fn (ConfiguracionRouter|RedVlan $c) => $dispositivos->has($c->dispositivo_id));
        $concesiones = ConcesionDhcp::all()->keyBy('dispositivo_id');

        // Cables vigentes: sus extremos quedan en la misma red.
        $cableadas = [];
        $extremos = DB::table('extremos_conexion as e')
            ->join('conexiones as c', 'c.id', '=', 'e.conexion_id')
            ->join('interfaces as i', 'i.id', '=', 'e.interfaz_id')
            ->where('e.activo', true)->whereNull('c.fin_en')->where('i.clase', 'fisica')
            ->whereIn('i.dispositivo_id', $dispositivos->keys())
            ->get(['e.conexion_id', 'e.interfaz_id']);
        $this->capa = new Capa2;
        foreach ($extremos->groupBy('conexion_id') as $grupo) {
            $ids = $grupo->pluck('interfaz_id')->unique()->values();
            foreach ($ids as $id) {
                $cableadas[$id] = true;
            }
            for ($k = 1; $k < $ids->count(); $k++) {
                $this->unir("i{$ids[0]}", "i{$ids[$k]}");
                $this->capa->cable($ids[0], $ids[$k]);
            }
        }
        $asociaciones = $this->wifi->asociacionesDe($dispositivos->keys());

        $wan = [];
        foreach ($dispositivos as $d) {
            $tipo = $d->modelo->tipo;
            if ($tipo->es_pasivo || $tipo->es_rack) {
                continue;
            }
            $suyas = $interfaces->get($d->id, collect());
            $clase = in_array($tipo->icono, self::PUENTES, true) ? 'puente' : ($tipo->icono === 'router' ? 'router' : 'cliente');
            if ($clase === 'router') {
                $wan[$d->id] = self::interfazWan($suyas, $configs->get($d->id));
            }
            foreach ($suyas as $i) {
                $this->capa->puerto($i->id, $d->id, $i->agregacion_id ?? $i->id, $clase === 'router' && $i->id === $wan[$d->id]?->id ? 'wan' : $clase);
            }
        }
        $ssid = DB::table('redes_inalambricas as r')->join('vlans as v', 'v.id', '=', 'r.vlan_id')->where('r.activa', true)
            ->whereIn('r.dispositivo_id', $dispositivos->keys())->get(['r.id', 'r.dispositivo_id', 'v.numero', 'r.vlan_id'])->keyBy('id');
        $this->cargarVlans($configs, $ssid);

        $unidos = [];
        foreach ($dispositivos as $d) {
            $letra = match (true) {
                in_array($d->modelo->tipo->icono, self::PUENTES, true) => 'd',
                $d->modelo->tipo->icono === 'router' => 'l',
                default => null,
            };
            if ($letra === null) {
                continue;
            }
            $unidos[$d->id] = $letra;
            $this->adyacencia["{$letra}{$d->id}"] ??= [];
            foreach ($interfaces->get($d->id, collect()) as $i) {
                if ($this->capa->datos($i->id)['clase'] === 'wan') {
                    continue;
                }
                $this->unir("i{$i->id}", $letra.self::clave($d->id, $this->capa->entrada($i->id, 0)));
                // Las tramas con etiqueta van por el mismo cable, aparte de las que van sin ella.
                foreach ($this->capa->etiquetas($i->id) as $v) {
                    $this->unir("i{$i->id}#{$v}", $letra.self::clave($d->id, $v));
                    $otro = $this->capa->accesoDe($i->id);
                    if ($otro !== null && $i->id < $otro) {
                        $this->unir("i{$i->id}#{$v}", "i{$otro}#{$v}");
                    }
                }
            }
        }
        foreach ($configs->keys() as $k) {
            $this->adyacencia["l{$k}"] ??= [];
        }

        // Wi-Fi: el cliente queda en la red del AP (o del router que emite), en la VLAN de su SSID.
        $wifiDe = [];
        $vlanWifi = [];
        foreach ($asociaciones as $a) {
            $emisor = $a->red->dispositivo_id;
            if (! isset($unidos[$emisor]) || ! $dispositivos->has($a->dispositivo_id)) {
                continue;
            }
            $numero = $ssid->get($a->red_inalambrica_id)?->numero ?? Capa2::PREDETERMINADA;
            $wifiDe[$a->dispositivo_id] = $a->interfaz_id;
            $vlanWifi[$a->interfaz_id] = [$emisor, $numero];
            $this->unir("i{$a->interfaz_id}", $unidos[$emisor].self::clave($emisor, $numero));
        }
        $this->numerarRedes();

        // Servidores DHCP y redes LAN de cada red.
        $servidores = [];
        $lanes = [];
        foreach ($configs as $k => $c) {
            $n = $this->red["l{$k}"] ?? null;
            $lanes[$n][] = $k;
            if ($c->dhcp_activo && $this->rango($c) !== null) {
                $servidores[$n][] = $k;
            }
        }

        // Punto por el que cada equipo llega a la red.
        $estado = [];
        foreach ($dispositivos as $d) {
            $tipo = $d->modelo->tipo;
            $clase = match (true) {
                $tipo->es_pasivo || $tipo->es_rack => null,
                $tipo->icono === 'router' => 'router',
                in_array($tipo->icono, self::PUENTES, true) => 'puente',
                default => 'cliente',
            };
            if ($clase === null) {
                continue;
            }
            $nodo = match ($clase) {
                'puente' => "d{$d->id}",
                'router' => ($wan[$d->id] && isset($cableadas[$wan[$d->id]->id])) ? "i{$wan[$d->id]->id}" : null,
                default => $this->accesoCliente($interfaces->get($d->id, collect()), $cableadas, $wifiDe[$d->id] ?? null),
            };
            $estado[$d->id] = [
                'clase' => $clase,
                'nodo' => $nodo,
                'red' => $nodo !== null ? ($this->red[$nodo] ?? null) : null,
                'modo' => $d->modo_ip,
                'ip' => null,
                'prefijo' => null,
                'puerta_enlace' => null,
                'dns' => null,
                'origen' => null,
                'servidor_id' => null,
                'local' => null,
                'vlan' => null,
                'vlan_cortada' => false,
                'acceso' => null,
                'por_wifi' => false,
                'alertas' => [],
            ];
        }

        // IP estáticas: ocupan su dirección en su red (el DHCP las salta).
        $ocupadas = [];
        foreach ($estado as $id => &$e) {
            if ($e['modo'] === 'estatica' && $dispositivos[$id]->direccion_ip) {
                $d = $dispositivos[$id];
                $e = array_merge($e, [
                    'ip' => $d->direccion_ip, 'prefijo' => $d->prefijo_ip ?? 24, 'puerta_enlace' => $d->puerta_enlace_ip,
                    'dns' => $d->dns_ip, 'origen' => 'estatica',
                ]);
                if ($e['red'] !== null) {
                    $ocupadas[$e['red']][Ipv4::aEntero($d->direccion_ip)] = true;
                }
            }
        }
        unset($e);
        // Las reservadas tampoco las entrega el DHCP.
        $reservadas = AsignacionIp::reservas()->pluck('direccion')->map(Ipv4::aEntero(...))->all();
        foreach ($lanes as $n => $routers) {
            foreach ($routers as $r) {
                $ocupadas[$n][Ipv4::aEntero($configs[$r]->ip_lan)] = true;
                foreach ($reservadas as $ip) {
                    if ($this->enRed($ip, $configs[$r])) {
                        $ocupadas[$n][$ip] = true;
                    }
                }
            }
        }

        // Elección del servidor de cada equipo en DHCP.
        $pendientes = [];
        foreach ($estado as $id => &$e) {
            if ($e['modo'] !== 'dhcp' || ! $this->pideIp($dispositivos[$id])) {
                continue;
            }
            $candidatos = $e['red'] === null ? [] : array_values(array_filter($servidores[$e['red']] ?? [], fn ($s) => $configs[$s]->dispositivo_id !== $id));
            if ($e['nodo'] === null || $candidatos === []) {
                continue;
            }
            $previo = $concesiones->get($id)?->servidor_id;
            $delPrevio = array_values(array_filter($candidatos, fn ($s) => $configs[$s]->dispositivo_id === $previo));
            $e['local'] = match (true) {
                $delPrevio !== [] => $delPrevio[0],
                count($candidatos) === 1 => $candidatos[0],
                default => $this->masCercano($e['nodo'], $candidatos),
            };
            $e['servidor_id'] = $configs[$e['local']]->dispositivo_id;
            $pendientes[] = $id;
        }
        unset($e);

        // Primero se renuevan las concesiones válidas; luego se entregan las nuevas, por orden de equipo.
        $tomadas = [];
        $conservar = [];
        foreach ($pendientes as $id) {
            $c = $concesiones->get($id);
            $s = $estado[$id]['local'];
            $ip = $c ? Ipv4::aEntero($c->direccion) : null;
            [$desde, $hasta] = $this->rango($configs[$s]);
            if ($c && $c->servidor_id === $configs[$s]->dispositivo_id && $ip >= $desde && $ip <= $hasta
                && ! isset($ocupadas[$estado[$id]['red']][$ip]) && ! isset($tomadas[$s][$ip])) {
                $tomadas[$s][$ip] = $id;
                $conservar[$id] = $ip;
            }
        }
        $asignadas = $conservar;
        foreach ($pendientes as $id) {
            if (isset($asignadas[$id])) {
                continue;
            }
            $s = $estado[$id]['local'];
            [$desde, $hasta] = $this->rango($configs[$s]);
            for ($ip = $desde; $ip <= $hasta; $ip++) {
                if (! isset($ocupadas[$estado[$id]['red']][$ip]) && ! isset($tomadas[$s][$ip])) {
                    $tomadas[$s][$ip] = $id;
                    $asignadas[$id] = $ip;
                    break;
                }
            }
        }

        // Resultado de cada equipo en DHCP.
        foreach ($estado as $id => &$e) {
            if ($e['modo'] !== 'dhcp') {
                continue;
            }
            $d = $dispositivos[$id];
            if (isset($asignadas[$id])) {
                $c = $configs[$e['local']];
                $e = array_merge($e, [
                    'ip' => Ipv4::aTexto($asignadas[$id]), 'prefijo' => $c->prefijo_lan, 'puerta_enlace' => $c->ip_lan,
                    'dns' => $c->dns ?: $c->ip_lan, 'origen' => 'dhcp',
                ]);

                continue;
            }
            if ($e['servidor_id'] !== null) {
                $e['alertas'][] = "Rango DHCP de {$dispositivos[$e['servidor_id']]->nombre} lleno: no le quedan IP libres.";
                $e['servidor_id'] = $e['local'] = null;
            }
            $e = match (true) {
                $e['nodo'] === null => array_merge($e, ['origen' => 'sin_conexion']),
                $e['clase'] === 'puente' && $d->ip_fabrica => array_merge($e, ['ip' => $d->ip_fabrica, 'prefijo' => $d->prefijo_ip ?? 24, 'origen' => 'fabrica']),
                $e['clase'] === 'cliente' => array_merge($e, ['ip' => $this->apipa($id), 'prefijo' => 16, 'origen' => 'apipa']),
                ! $this->pideIp($d) => array_merge($e, ['origen' => 'no_administrable']),
                default => array_merge($e, ['origen' => 'sin_ip']),
            };
        }
        unset($e);

        // Un equipo cableado al puerto WAN de un router no recibe IP de ese router: va en un puerto LAN.
        $wanPorRed = [];
        foreach ($wan as $routerId => $interfaz) {
            if ($interfaz && isset($cableadas[$interfaz->id]) && isset($this->red["i{$interfaz->id}"])) {
                $wanPorRed[$this->red["i{$interfaz->id}"]][] = $routerId;
            }
        }
        foreach ($estado as $id => &$e) {
            if ($e['clase'] !== 'router' && $e['origen'] !== 'dhcp' && $e['red'] !== null && isset($wanPorRed[$e['red']])) {
                foreach ($wanPorRed[$e['red']] as $routerId) {
                    $e['alertas'][] = "Conectado al puerto WAN de {$dispositivos[$routerId]->nombre}: los equipos van en un puerto LAN.";
                }
            }
        }
        unset($e);

        $this->guardarConcesiones($concesiones, $asignadas, $estado);
        $this->vlans($estado, $dispositivos, $interfaces, $configs, $lanes, $vlanWifi);
        $this->alertas($estado, $dispositivos, $configs, $servidores, $lanes);
        $this->internet($estado, $configs, $lanes);
        // La red IPv6 es la de la red local del router; las de VLAN van solo con IPv4.
        $this->ipv6->aplicar($estado, $dispositivos, $interfaces, $configs, array_map(fn (array $k) => array_values(array_filter($k, is_int(...))), $lanes));

        return $estado;
    }

    /** Modo y VLAN de cada puerto, y las VLAN que cada router o AP usa en sus propias redes. */
    private function cargarVlans(Collection $configs, Collection $ssid): void
    {
        $puertos = DB::table('interfaces as i')->whereNotNull('i.modo_puerto')
            ->leftJoin('vlans as a', 'a.id', '=', 'i.vlan_acceso_id')->leftJoin('vlans as n', 'n.id', '=', 'i.vlan_nativa_id')
            ->get(['i.id', 'i.modo_puerto', 'a.numero as acceso', 'a.id as acceso_id', 'n.numero as nativa', 'n.id as nativa_id']);
        $permitidas = DB::table('interfaz_vlan as iv')->join('vlans as v', 'v.id', '=', 'iv.vlan_id')
            ->get(['iv.interfaz_id', 'v.numero', 'v.id'])->groupBy('interfaz_id');
        $this->idVlan = [];
        foreach ($puertos as $p) {
            $suyas = $permitidas->get($p->id, collect());
            foreach ([[$p->acceso, $p->acceso_id], [$p->nativa, $p->nativa_id], ...$suyas->map(fn (object $v) => [$v->numero, $v->id])] as [$numero, $id]) {
                if ($numero !== null) {
                    $this->idVlan[$numero] ??= $id;
                }
            }
            // Si se borró su VLAN, el puerto queda como sin configurar.
            $modo = $p->modo_puerto === 'acceso' && $p->acceso === null ? null : $p->modo_puerto;
            $this->capa->configurar($p->id, $modo, $p->acceso, $p->nativa, $suyas->pluck('numero')->all());
        }
        foreach ($configs as $c) {
            if ($c instanceof RedVlan) {
                $this->capa->agregarPropia($c->dispositivo_id, $c->vlan->numero);
                $this->idVlan[$c->vlan->numero] = $c->vlan_id;
            }
        }
        foreach ($ssid as $r) {
            $this->capa->agregarPropia($r->dispositivo_id, $r->numero);
            $this->idVlan[$r->numero] = $r->vlan_id;
        }
    }

    /**
     * VLAN en la que está cada equipo final y, si ahí no hay router, qué tramo no la deja llegar.
     *
     * @param  array<int, array<string, mixed>>  $estado
     * @param  array<int, array{0: int, 1: int}>  $vlanWifi  interfaz inalámbrica → emisor y VLAN de su red
     */
    private function vlans(array &$estado, Collection $dispositivos, Collection $interfaces, Collection $configs, array $lanes, array $vlanWifi): void
    {
        $enRed = [];
        foreach ($this->red as $nodo => $n) {
            if ($nodo[0] !== 'i' && str_contains($nodo, '#')) {
                $enRed[$n][(int) substr(strstr($nodo, '#'), 1)] = true;
            }
        }
        $vlans = Vlan::whereIn('id', $this->idVlan)->get()->keyBy('id');
        $vlan = fn (int $numero) => $vlans->get($this->idVlan[$numero] ?? 0);
        $routers = $configs->keys()->filter(fn (int|string $k) => is_int($k))->values()->all();
        $caminos = [];
        foreach ($estado as &$e) {
            if ($e['nodo'] === null || $e['nodo'][0] !== 'i') {
                continue;
            }
            $puerto = (int) substr($e['nodo'], 1);
            $acceso = isset($vlanWifi[$puerto]) ? null : $this->capa->accesoDe($puerto);
            [$equipo, $actual] = $vlanWifi[$puerto] ?? ($acceso ? [$this->capa->datos($acceso)['dispositivo'], $this->capa->entrada($acceso, 0)] : [null, null]);
            if ($equipo === null) {
                continue;
            }
            $e['acceso'] = $acceso;
            $e['por_wifi'] = $acceso === null;
            // Detrás de un switch sin VLAN, la del puerto que lo alimenta.
            $otras = array_keys($enRed[$e['red']] ?? []);
            $numero = $actual !== Capa2::PREDETERMINADA ? $actual : (count($otras) === 1 ? $otras[0] : Capa2::PREDETERMINADA);
            $e['vlan'] = $numero === Capa2::PREDETERMINADA ? null : InterfazRedRecurso::vlan($vlan($numero));
            if ($e['clase'] !== 'cliente' || isset($lanes[$e['red']])) {
                continue;
            }
            $caminos["{$equipo}:{$actual}:{$numero}"] ??= $this->corte($equipo, $actual, $numero, $routers, $configs, $dispositivos, $interfaces, $vlan($numero));
            [$texto, $e['vlan_cortada']] = $caminos["{$equipo}:{$actual}:{$numero}"];
            if ($texto !== null) {
                $e['alertas'][] = $texto;
            }
        }
        unset($e);
    }

    /** @return array{0: ?string, 1: bool} el aviso, y si se arregla habilitando el camino o dándole red a la VLAN */
    private function corte(int $equipo, int $actual, int $numero, array $routers, Collection $configs, Collection $dispositivos, Collection $interfaces, ?Vlan $vlan): array
    {
        $predeterminada = $numero === Capa2::PREDETERMINADA;
        $nombre = $vlan && ! $predeterminada ? "La VLAN {$numero} {$vlan->nombre}" : "La VLAN {$numero}".($predeterminada ? ' (puertos sin VLAN)' : '');
        $conRed = $predeterminada ? $routers : array_values(array_filter($routers, fn (int $r) => $configs->has("{$r}#{$numero}")));
        $camino = $this->capa->camino($equipo, $actual, $numero, $conRed);
        if ($camino === null) {
            return ! $predeterminada && $this->capa->camino($equipo, $actual, $numero, $routers)
                ? ["{$nombre} no tiene red en ningún router: sus equipos no reciben IP.", true]
                : [null, false];
        }
        if ($camino['reparar'] === []) {
            return [null, false];
        }
        // El primer puerto del tramo que no la deja pasar.
        [$p, $q] = $camino['reparar'][0];
        $corta = $this->capa->entrada($p, $numero) === $numero ? $q : $p;
        $d = $this->capa->datos($corta)['dispositivo'];
        $puerto = $interfaces->get($d)->firstWhere('id', $corta)->nombre;

        return ["{$nombre} no llega a {$dispositivos[$camino['router']]->nombre}: no pasa por el puerto {$puerto} de {$dispositivos[$d]->nombre}.", true];
    }

    /** Un switch no administrable (sin IP de fábrica) no pide IP; el AP y los demás equipos sí. */
    private function pideIp(Dispositivo $d): bool
    {
        return $d->modelo->tipo->icono !== 'switch' || $d->ip_fabrica !== null;
    }

    /** Cable antes que Wi-Fi: el primer puerto habilitado con cable, o la interfaz inalámbrica conectada. */
    private function accesoCliente(Collection $interfaces, array $cableadas, ?int $wifi): ?string
    {
        $cable = $interfaces->first(fn (object $i) => $i->habilitada && isset($cableadas[$i->id]));

        return $cable ? "i{$cable->id}" : ($wifi ? "i{$wifi}" : null);
    }

    private function unir(string $a, string $b): void
    {
        $this->adyacencia[$a][] = $b;
        $this->adyacencia[$b][] = $a;
    }

    private function numerarRedes(): void
    {
        $n = 0;
        foreach (array_keys($this->adyacencia) as $inicio) {
            if (isset($this->red[$inicio])) {
                continue;
            }
            $n++;
            $this->red[$inicio] = $n;
            $pila = [$inicio];
            while ($pila) {
                foreach ($this->adyacencia[array_pop($pila)] as $vecino) {
                    if (! isset($this->red[$vecino])) {
                        $this->red[$vecino] = $n;
                        $pila[] = $vecino;
                    }
                }
            }
        }
    }

    /** Dos DHCP en la misma red: responde el más cercano en saltos (empate: el registrado primero). */
    private function masCercano(string $desde, array $candidatos): int|string
    {
        $buscados = [];
        foreach ($candidatos as $s) {
            $buscados["l{$s}"] = $s;
        }
        $distancia = [$desde => 0];
        $cola = [$desde];
        $mejor = null;
        for ($k = 0; $k < count($cola); $k++) {
            $x = $cola[$k];
            if ($mejor !== null && $distancia[$x] > $mejor[0]) {
                break;
            }
            if (isset($buscados[$x])) {
                $id = $buscados[$x];
                $mejor = $mejor === null || (int) $id < (int) $mejor[1] ? [$distancia[$x], $id] : $mejor;
            }
            foreach ($this->adyacencia[$x] ?? [] as $y) {
                if (! isset($distancia[$y])) {
                    $distancia[$y] = $distancia[$x] + 1;
                    $cola[] = $y;
                }
            }
        }

        return $mejor[1] ?? $candidatos[0];
    }

    /** Rango que entrega el router, sin su propia IP LAN; null si está mal formado. @return array{0: int, 1: int}|null */
    public function rango(ConfiguracionRouter|RedVlan $c): ?array
    {
        $desde = Ipv4::aEntero($c->dhcp_inicio);
        $hasta = Ipv4::aEntero($c->dhcp_fin);

        return $desde !== null && $hasta !== null && $desde <= $hasta ? [$desde, $hasta] : null;
    }

    /** 169.254.x.y fija por equipo (en la realidad se elige al azar y se comprueba que esté libre). */
    private function apipa(int $id): string
    {
        return '169.254.'.(1 + intdiv($id, 254) % 254).'.'.(1 + $id % 254);
    }

    /** Guarda solo lo que cambió: nuevas, movidas y liberadas. */
    private function guardarConcesiones(Collection $concesiones, array $asignadas, array $estado): void
    {
        foreach ($concesiones as $id => $c) {
            if (! isset($asignadas[$id])) {
                $c->delete();
            }
        }
        // Primero se liberan las que cambian de IP, para no chocar con la restricción de unicidad.
        $cambian = [];
        foreach ($asignadas as $id => $ip) {
            $texto = Ipv4::aTexto($ip);
            $c = $concesiones->get($id);
            if ($c && ($c->servidor_id !== $estado[$id]['servidor_id'] || $c->direccion !== $texto)) {
                $c->delete();
                $cambian[$id] = $texto;
            } elseif (! $c) {
                $cambian[$id] = $texto;
            }
        }
        foreach ($cambian as $id => $texto) {
            ConcesionDhcp::create(['dispositivo_id' => $id, 'servidor_id' => $estado[$id]['servidor_id'], 'direccion' => $texto]);
        }
    }

    /** @param  array<int, array<string, mixed>>  $estado */
    private function alertas(array &$estado, Collection $dispositivos, Collection $configs, array $servidores, array $lanes): void
    {
        $nombre = fn (int $id) => $dispositivos[$id]->nombre;
        $delRouter = fn (int|string $k) => $configs[$k]->dispositivo_id;

        // Dos o más DHCP en la misma red (servidor no autorizado).
        foreach ($servidores as $n => $lista) {
            if (count($lista) < 2) {
                continue;
            }
            $routers = array_values(array_unique(array_map($delRouter, $lista)));
            $texto = count($routers) > 1
                ? 'Dos servidores DHCP en la misma red: '.implode(' y ', array_map($nombre, $routers)).'. Cada equipo toma IP del más cercano; deje uno solo.'
                : "Dos redes de {$nombre($routers[0])} quedaron unidas: algún cable tiene una VLAN distinta en cada extremo.";
            foreach ($estado as $id => &$e) {
                if ($e['red'] === $n || in_array($id, $routers, true)) {
                    $e['alertas'][] = $texto;
                }
            }
            unset($e);
        }

        // IP repetidas en una misma red (incluida la LAN de los routers).
        $porIp = [];
        foreach ($estado as $id => $e) {
            if ($e['red'] !== null && $e['ip'] && $e['origen'] !== 'apipa') {
                $porIp[$e['red']][$e['ip']][] = $id;
            }
        }
        foreach ($lanes as $n => $routers) {
            foreach ($routers as $r) {
                $porIp[$n][$configs[$r]->ip_lan][] = $delRouter($r);
            }
        }
        foreach ($porIp as $ips) {
            foreach ($ips as $ip => $ids) {
                $ids = array_values(array_unique($ids));
                if (count($ids) < 2) {
                    continue;
                }
                foreach ($ids as $id) {
                    $otros = implode(', ', array_map($nombre, array_filter($ids, fn ($x) => $x !== $id)));
                    $estado[$id]['alertas'][] = "IP {$ip} duplicada con {$otros}: ninguno de los dos funciona bien.";
                }
            }
        }

        foreach ($estado as $id => &$e) {
            // IP estática fuera de la red LAN de su red física, o con otra máscara.
            if ($e['origen'] === 'estatica' && $e['red'] !== null && ! empty($lanes[$e['red']])) {
                $ip = Ipv4::aEntero($e['ip']);
                $suyas = collect($lanes[$e['red']])->map(fn ($r) => $configs[$r])->filter(fn ($c) => $this->enRed($ip, $c));
                if ($suyas->isNotEmpty() && ! $suyas->contains('prefijo_lan', $e['prefijo'])) {
                    $c = $suyas->first();
                    $e['alertas'][] = 'La máscara no coincide con la de la red: '.Ipv4::mascara($e['prefijo']).". {$nombre($c->dispositivo_id)} usa ".Ipv4::mascara($c->prefijo_lan).'.';
                }
                if ($suyas->isEmpty()) {
                    $r = $configs[$lanes[$e['red']][0]];
                    $e['alertas'][] = "IP fuera de la red de {$nombre($r->dispositivo_id)} ({$this->textoRed($r)}): sin conectividad.";
                }
            }
            if ($e['origen'] === 'estatica' && $e['puerta_enlace'] && $e['ip']) {
                $red = Ipv4::cidr("{$e['ip']}/{$e['prefijo']}");
                $gw = Ipv4::aEntero($e['puerta_enlace']);
                if ($red && $gw !== null && ($gw < $red['red'] || $gw > $red['difusion'])) {
                    $e['alertas'][] = 'La puerta de enlace no está en la red de la IP.';
                }
            }
            // Router: su WAN no puede estar en la misma red que su LAN.
            if ($e['clase'] === 'router' && $e['ip'] && ($c = $configs->get($id)) && $this->enRed(Ipv4::aEntero($e['ip']), $c)) {
                $e['alertas'][] = "WAN y LAN de {$nombre($id)} se solapan ({$this->textoRed($c)}): cambie la red LAN.";
            }
            if ($e['origen'] === 'sin_ip' && $e['clase'] === 'router' && $e['nodo'] !== null) {
                $e['alertas'][] = 'El puerto WAN no recibe IP: no hay DHCP del otro lado.';
            }
        }
        unset($e);
    }

    /** Hay internet si la cadena de routers llega a uno con salida al proveedor. */
    private function internet(array &$estado, Collection $configs, array $lanes): void
    {
        $memo = [];
        $router = function (int $id, array $vistos) use (&$router, &$memo, $estado, $configs, $lanes): bool {
            if (isset($memo[$id])) {
                return $memo[$id];
            }
            if (in_array($id, $vistos, true) || ! $configs->has($id)) {
                return false;
            }
            $c = $configs[$id];
            $arriba = $this->routerDe($estado[$id] ?? null, $configs, $lanes);

            return $memo[$id] = $c->salida_internet || ($arriba !== null && $router($arriba, [...$vistos, $id]));
        };
        foreach ($estado as $id => &$e) {
            $r = $e['clase'] === 'router' ? $id : $this->routerDe($e, $configs, $lanes);
            $e['internet'] = $r !== null && $router($r, []);
        }
        unset($e);
    }

    /** Router que da salida al equipo: el que le dio IP o, con IP estática, el de su puerta de enlace si ambos se alcanzan. */
    private function routerDe(?array $e, Collection $configs, array $lanes): ?int
    {
        if ($e === null) {
            return null;
        }
        if ($e['origen'] === 'dhcp') {
            return $e['servidor_id'];
        }
        if ($e['origen'] === 'estatica' && $e['red'] !== null && $e['puerta_enlace']) {
            $ip = Ipv4::aEntero($e['ip']);
            $puerta = Ipv4::aEntero($e['puerta_enlace']);
            $suya = Ipv4::cidr("{$e['ip']}/{$e['prefijo']}");
            if (! $suya || $puerta < $suya['red'] || $puerta > $suya['difusion']) {
                return null;
            }
            foreach ($lanes[$e['red']] ?? [] as $r) {
                if ($configs[$r]->ip_lan === $e['puerta_enlace'] && $this->enRed($ip, $configs[$r])) {
                    return $configs[$r]->dispositivo_id;
                }
            }
        }

        return null;
    }

    public function enRed(?int $ip, ConfiguracionRouter|RedVlan $c): bool
    {
        $red = Ipv4::cidr("{$c->ip_lan}/{$c->prefijo_lan}");

        return $ip !== null && $red !== null && $ip >= $red['red'] && $ip <= $red['difusion'];
    }

    public function textoRed(ConfiguracionRouter|RedVlan $c): string
    {
        $red = Ipv4::cidr("{$c->ip_lan}/{$c->prefijo_lan}");

        return $red ? Ipv4::aTexto($red['red'])."/{$c->prefijo_lan}" : "{$c->ip_lan}/{$c->prefijo_lan}";
    }
}
