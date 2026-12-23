<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Prueba de conexión (ping) sobre lo registrado: no envía nada a la red real.
 *
 * Sigue el mensaje como lo haría cada equipo con su IP, su máscara y su puerta de enlace: si el destino es de su red lo
 * entrega directo y, si no, lo pasa a su router. Luego sigue la respuesta, que puede fallar aunque la ida funcione. Un
 * router que saca el mensaje por su puerto WAN pone su propia IP (NAT): la respuesta vuelve a él y él la entrega.
 * Un equipo averiado o en mantenimiento no responde ni deja pasar; si hay otro camino, el mensaje va por ese.
 * Explica el resultado en palabras simples, con el lugar donde se corta y cómo arreglarlo.
 *
 * @phpstan-type Puerta array{nodo: string, ip: int, prefijo: int, puerta_enlace: ?int, vlan: ?array<string, mixed>}
 * @phpstan-type Falla array{texto: string, solucion: string, equipo: int, corte: array{0: int, 1: ?int}, nodos: list<string>}
 */
class ServicioPing
{
    private const MAX_SALTOS = 16;

    private const DETENIDOS = ['averiado', 'en_mantenimiento'];

    /** @var array<int, array<string, mixed>> */
    private array $estado = [];

    /** @var Collection<int|string, ConfiguracionRouter|RedVlan> */
    private Collection $redes;

    /** @var Collection<int, Dispositivo> */
    private Collection $equipos;

    /** @var array<int, list<Puerta>> */
    private array $puertas = [];

    /** @var list<int> equipos averiados o en mantenimiento */
    private array $detenidos = [];

    private Usuario $usuario;

    public function __construct(private ServicioRedIp $red, private ServicioAccesoInfraestructura $acceso, private ConsultaInventario $inventario) {}

    /**
     * @param  ?Dispositivo  $destino  null: internet
     * @return array<string, mixed>
     */
    public function probar(Dispositivo $origen, ?Dispositivo $destino, Usuario $usuario): array
    {
        $this->usuario = $usuario;
        $this->cargar();
        // Primero lo básico: los dos conectados y con IP.
        $pasos = [];
        foreach ([[$origen, $destino], [$destino, $origen]] as [$equipo, $otro]) {
            if ($equipo === null) {
                continue;
            }
            if ($falla = $this->sinRed($equipo, $otro?->id)) {
                return $this->resultado($origen, $destino, $pasos, $falla, []);
            }
            $pasos[] = $this->pasoIp($equipo->id);
        }

        // Un router tiene varias IP: se prueba primero con la que comparte red con el origen.
        $mejor = null;
        foreach ($destino ? $this->direccionesDe($destino->id, $origen->id) : [null] as $ip) {
            $intento = $this->intentar($origen->id, $destino?->id, $ip);
            if ($intento['falla'] === null) {
                $mejor = $intento;
                break;
            }
            $mejor ??= $intento;
        }

        return $this->resultado($origen, $destino, [...$pasos, ...$mejor['pasos']], $mejor['falla'], $mejor['tramos'], $mejor['ip']);
    }

    /** @return list<array<string, mixed>> equipos con IP, por nombre o por IP */
    public function destinos(string $buscar, Usuario $usuario): array
    {
        $this->cargar();
        $texto = Str::lower(Str::ascii(trim($buscar)));
        $ips = fn (int $id) => array_map(fn (array $p) => Ipv4::aTexto($p['ip']), $this->puertas($id));
        $coinciden = $this->equipos->filter(fn (Dispositivo $d) => str_contains(Str::lower(Str::ascii($d->nombre)), $texto)
            || collect($ips($d->id))->contains(fn (string $ip) => str_contains($ip, $texto)));

        return $this->inventario->visibles($usuario)->whereKey($coinciden->keys())->with(['modelo.tipo', 'ambiente.piso.edificio'])
            ->orderBy('nombre')->limit(8)->get()
            ->map(fn (Dispositivo $d) => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'icono' => $d->modelo->tipo->icono,
                'ip' => $ips($d->id)[0] ?? null,
                'lugar' => "{$d->ambiente->piso->edificio->nombre} · {$d->ambiente->piso->nombre} · {$d->ambiente->nombre}",
            ])->all();
    }

    private function cargar(): void
    {
        $this->puertas = [];
        $this->estado = $this->red->calcular();
        $this->redes = $this->red->locales()->filter(fn (ConfiguracionRouter|RedVlan $c) => isset($this->estado[$c->dispositivo_id]));
        $this->equipos = Dispositivo::whereKey(array_keys($this->estado))->with('modelo.tipo')->get()->keyBy('id');
        $this->detenidos = $this->equipos->whereIn('estado', self::DETENIDOS)->keys()->all();
    }

    /**
     * Las IP con las que un equipo está en la red: una en un equipo final; en un router, la de cada red suya y la de su WAN.
     *
     * @return list<Puerta>
     */
    private function puertas(int $id): array
    {
        if (isset($this->puertas[$id])) {
            return $this->puertas[$id];
        }
        $puertas = [];
        foreach ($this->redes as $k => $c) {
            if ($c->dispositivo_id === $id) {
                $puertas[] = [
                    'nodo' => "l{$k}", 'ip' => Ipv4::aEntero($c->ip_lan), 'prefijo' => $c->prefijo_lan, 'puerta_enlace' => null,
                    'vlan' => $c instanceof RedVlan ? $c->vlan->only('numero', 'nombre') : null,
                ];
            }
        }
        $e = $this->estado[$id];
        if ($e['nodo'] !== null && $e['ip'] !== null) {
            $puertas[] = [
                'nodo' => $e['nodo'], 'ip' => Ipv4::aEntero($e['ip']), 'prefijo' => $e['prefijo'],
                'puerta_enlace' => Ipv4::aEntero($e['puerta_enlace']), 'vlan' => $e['vlan'],
            ];
        }

        return $this->puertas[$id] = $puertas;
    }

    /** @return list<int> */
    private function direccionesDe(int $id, int $origen): array
    {
        $redes = array_map(fn (array $p) => $this->red->redDe($p['nodo']), $this->puertas($origen));

        return collect($this->puertas($id))
            ->sortByDesc(fn (array $p) => in_array($this->red->redDe($p['nodo']), $redes, true))
            ->pluck('ip')->unique()->values()->all();
    }

    /**
     * Por qué un equipo no puede ni empezar: sin conexión, sin IP o con una provisional.
     *
     * @return Falla|null
     */
    private function sinRed(Dispositivo $d, ?int $otro): ?array
    {
        $tipo = $d->loadMissing('modelo.tipo')->modelo->tipo;
        $n = $d->nombre;
        $e = $this->estado[$d->id] ?? null;
        if ($tipo->es_pasivo || $tipo->es_rack) {
            return $this->falla($d->id, "{$n} no usa la red: no tiene IP ni responde.", 'Elija un equipo de red, como una PC, un switch o un router.');
        }
        if ($e === null) {
            return $this->falla($d->id, "{$n} todavía no está ubicado en un ambiente.", 'Ubíquelo en el plano y conéctelo.');
        }
        if (in_array($d->id, $this->detenidos, true)) {
            return $this->detenido($d->id, "{$n} está {$this->situacion($d->id)}: no responde.");
        }
        if ($this->puertas($d->id) === []) {
            return match (true) {
                $e['clase'] === 'router' => $this->falla($d->id, "{$n} no tiene una red configurada.", "Configure su red en la pestaña Red de {$n}."),
                $e['nodo'] === null => $this->falla(
                    $d->id,
                    "{$n} no está conectado: no tiene cable ni Wi-Fi.",
                    "Conéctele un cable en la topología física, o elija una red Wi-Fi en la pestaña Red de {$n}.",
                ),
                $e['origen'] === 'no_administrable' => $this->falla(
                    $d->id,
                    "{$n} no tiene una IP propia: deja pasar los mensajes, pero no responde.",
                    'Es normal en un switch sencillo. Pruebe con un equipo conectado a él.',
                ),
                default => $this->falla($d->id, "{$n} no tiene IP.", "Póngale una IP en la pestaña Red de {$n}, o active el DHCP de su router."),
            };
        }
        // Dos equipos con IP provisional en la misma red sí se comunican entre ellos.
        $iguales = $otro !== null && ($this->estado[$otro]['origen'] ?? null) === 'apipa' && $this->estado[$otro]['red'] === $e['red'];
        if ($e['origen'] === 'apipa' && ! $iguales) {
            return $e['vlan_cortada']
                ? $this->falla($d->id, "{$n} no recibió IP porque su VLAN no llega al router.", "Abra la pestaña Red de {$n}: ahí se arregla el camino de su VLAN.")
                : $this->falla($d->id, "{$n} no recibió IP de ningún router.", "Revise que su cable llegue a un router con DHCP activo, o póngale una IP manual en la pestaña Red de {$n}.");
        }

        return null;
    }

    /**
     * Ida y vuelta hasta una de las IP del destino.
     *
     * @return array{pasos: list<array<string, mixed>>, falla: ?Falla, tramos: list<array<string, mixed>>, ip: ?int}
     */
    private function intentar(int $a, ?int $b, ?int $ip): array
    {
        $ida = $this->enviar($a, $ip, $b);
        $fin = fn (array $pasos, ?array $falla) => ['pasos' => $pasos, 'falla' => $falla, 'tramos' => $ida['tramos'], 'ip' => $ip];
        $pasos = $this->pasosIda($ida, $b);
        if ($ida['falla']) {
            return $fin($pasos, $ida['falla']);
        }
        if ($b !== null && $ida['final'] !== $b) {
            $otro = $this->nombre($ida['final']);

            return $fin($pasos, $this->falla(
                $b,
                'La IP '.Ipv4::aTexto($ip)." se repite: en la red de {$this->nombre($a)} contesta {$otro} y no {$this->nombre($b)}.",
                'Use direcciones distintas en cada red: cambie la red de uno de los dos routers.',
                [$ida['final'], null],
            ));
        }
        if ($b === null) {
            $pasos[] = $this->paso('bien', "{$this->nombre($ida['final'])} tiene salida a internet.");
        }

        // La respuesta: deshace cada cambio de IP que hizo un router al sacar el mensaje por su WAN.
        $actual = $ida['final'];
        foreach (array_reverse($ida['fuentes']) as [$equipo, $fuente]) {
            $vuelta = $this->enviar($actual, $fuente, $equipo);
            if ($vuelta['falla'] || $vuelta['final'] !== $equipo) {
                $pasos[] = $this->paso('aviso', "El mensaje llega, pero la respuesta no vuelve a {$this->nombre($a)}.");
                $falla = $vuelta['falla'] ?? $this->falla(
                    $equipo,
                    "{$this->nombre($vuelta['final'])} tiene la misma IP que {$this->nombre($equipo)} y recibe su respuesta.",
                    'Cambie una de las dos IP.',
                    [$vuelta['final'], null],
                );

                // El dibujo muestra la ida; la respuesta se explica en los pasos.
                return $fin($pasos, ['nodos' => []] + $falla);
            }
            $actual = $equipo;
        }
        $pasos[] = $this->paso('bien', $b === null ? "La respuesta vuelve a {$this->nombre($a)}." : "{$this->nombre($b)} responde y la respuesta vuelve a {$this->nombre($a)}.");

        return $fin($pasos, null);
    }

    /** @return list<array<string, mixed>> */
    private function pasosIda(array $ida, ?int $b): array
    {
        $pasos = [];
        $tramos = $ida['tramos'];
        $hasta = array_column($tramos, 'hasta');
        $routers = $b === null ? $hasta : array_slice($hasta, 0, -1);
        if ($ida['falla'] === null && $tramos !== []) {
            $pasos[] = $this->paso('bien', match (true) {
                $b === null => "Para salir a internet pasa por {$this->lista($routers)}.",
                $routers === [] => 'Están en la misma red: se comunican directamente.',
                default => "Están en redes distintas: se comunican a través de {$this->lista($routers)}.",
            });
        }
        foreach ($tramos as $k => $t) {
            $medio = array_slice(array_column($this->recorrido([$t]), 'id'), 1, -1);
            $detalle = array_filter([
                $medio ? "Pasa por {$this->lista($medio)}" : null,
                $t['vlan'] ? "VLAN {$t['vlan']['numero']} {$t['vlan']['nombre']}" : null,
            ]);
            $pasos[] = $this->paso(
                'bien',
                $k === 0 ? "El mensaje llega a {$this->nombre($t['hasta'])}." : "{$this->nombre($t['desde'])} lo entrega a {$this->nombre($t['hasta'])}.",
                implode(' · ', $detalle) ?: null,
            );
        }

        return $pasos;
    }

    /**
     * Sigue un mensaje de router en router hasta el dueño de la IP (o hasta la salida a internet).
     *
     * @return array{tramos: list<array<string, mixed>>, final: int, fuentes: list<array{0: int, 1: int}>, falla: ?Falla}
     */
    private function enviar(int $desde, ?int $ip, ?int $destino): array
    {
        $x = $desde;
        $tramos = [];
        $fuentes = [];
        $vistos = [];
        $fin = function (?array $falla) use (&$x, &$tramos, &$fuentes): array {
            return ['tramos' => $tramos, 'final' => $x, 'fuentes' => $fuentes, 'falla' => $falla];
        };
        while (true) {
            $puertas = $this->puertas($x);
            if ($ip === null ? $this->daInternet($x) : in_array($ip, array_column($puertas, 'ip'), true)) {
                return $fin(null);
            }
            $n = $this->nombre($x);
            $esRouter = $this->estado[$x]['clase'] === 'router';
            if ($x !== $desde && ! $esRouter) {
                $previo = $tramos[count($tramos) - 1]['desde'];

                return $fin($this->falla($previo, "La puerta de enlace de {$this->nombre($previo)} es {$n}, que no es un router.", 'Ponga como puerta de enlace la IP de su router.', [$x, null]));
            }
            if (isset($vistos[$x]) || count($vistos) >= self::MAX_SALTOS) {
                return $fin($this->falla($x, 'El mensaje da vueltas entre routers y nunca llega.', 'Revise las puertas de enlace de los routers del camino.'));
            }
            $vistos[$x] = true;

            // Por la red que contiene al destino (la más pequeña) o, si ninguna, por la puerta de enlace.
            $directa = $ip === null ? null : collect($puertas)->filter(fn (array $p) => $this->contiene($p, $ip))->sortByDesc('prefijo')->first();
            $sale = $directa ?? collect($puertas)->first(fn (array $p) => $p['puerta_enlace'] !== null);
            if ($sale === null) {
                return $fin($esRouter ? $this->routerSinRuta($x, $ip, $destino, $desde) : $this->sinPuerta($x, $ip));
            }
            $siguiente = $directa ? $ip : $sale['puerta_enlace'];
            if (! $directa && ! $this->contiene($sale, $siguiente)) {
                return $fin($this->falla(
                    $x,
                    "La puerta de enlace de {$n} (".Ipv4::aTexto($siguiente).') no es de su misma red.',
                    "Corrija la puerta de enlace en la pestaña Red de {$n}, o use IP automática.",
                ));
            }
            // Por el puerto WAN un router pone su propia IP.
            if ($fuentes === [] || ($esRouter && $sale['nodo'][0] === 'i')) {
                $fuentes[] = [$x, $sale['ip']];
            }
            $duenio = $this->duenio($sale, $siguiente, $x);
            if ($duenio === null) {
                return $fin($this->noAlcanza($x, $sale, $siguiente, $directa ? $destino : null, $directa !== null));
            }
            [$id, $puerta] = $duenio;
            $nodos = $this->red->camino($sale['nodo'], $puerta['nodo'], $this->detenidos);
            if ($nodos === []) {
                return $fin($this->pasaPorDetenido($x, $this->red->camino($sale['nodo'], $puerta['nodo'])));
            }
            $tramos[] = ['desde' => $x, 'hasta' => $id, 'nodos' => $nodos, 'vlan' => $sale['vlan'] ?? $puerta['vlan']];
            $x = $id;
        }
    }

    /**
     * No hay camino sin un equipo detenido: se corta en el primero.
     *
     * @param  list<string>  $nodos
     * @return Falla
     */
    private function pasaPorDetenido(int $x, array $nodos): array
    {
        $antes = $x;
        foreach ($nodos as $k => $nodo) {
            $id = $this->red->equipoDe($nodo);
            if (in_array($id, $this->detenidos, true)) {
                return $this->detenido($id, "{$this->nombre($id)} está {$this->situacion($id)} y el mensaje tiene que pasar por ese equipo.", [$antes, $id], array_slice($nodos, 0, $k));
            }
            $antes = $id ?? $antes;
        }

        return $this->falla($x, "No hay camino desde {$this->nombre($x)}.", 'Revise los cables en la topología física.');
    }

    /**
     * @param  array{0: int, 1: ?int}|null  $corte
     * @param  list<string>  $nodos
     * @return Falla
     */
    private function detenido(int $id, string $texto, ?array $corte = null, array $nodos = []): array
    {
        return $this->falla(
            $id,
            $texto,
            $this->ve($this->equipos[$id])
                ? "Cuando {$this->nombre($id)} vuelva a funcionar, cambie su estado a «En uso»."
                : 'Consulte al encargado de esa área cuándo vuelve a funcionar.',
            $corte,
            $nodos,
        );
    }

    /** «averiado» o «en mantenimiento». */
    private function situacion(int $id): string
    {
        return Str::lower(Dispositivo::ETIQUETAS_ESTADO[$this->equipos[$id]->estado]);
    }

    /** @param  Puerta  $puerta */
    private function contiene(array $puerta, int $ip): bool
    {
        $red = Ipv4::cidr(Ipv4::aTexto($puerta['ip'])."/{$puerta['prefijo']}");

        return $ip >= $red['red'] && $ip <= $red['difusion'];
    }

    private function daInternet(int $id): bool
    {
        return (bool) $this->redes->get($id)?->salida_internet;
    }

    /**
     * Quién tiene la IP entre los que están unidos a esa puerta.
     *
     * @param  Puerta  $puerta
     * @return array{0: int, 1: Puerta}|null
     */
    private function duenio(array $puerta, int $ip, int $menos): ?array
    {
        $red = $this->red->redDe($puerta['nodo']);

        return $this->conIp($ip, fn (int $id, array $p) => $id !== $menos && $this->red->redDe($p['nodo']) === $red);
    }

    /**
     * @param  Closure(int, Puerta): bool  $cumple
     * @return array{0: int, 1: Puerta}|null
     */
    private function conIp(int $ip, Closure $cumple): ?array
    {
        foreach (array_keys($this->estado) as $id) {
            foreach ($this->puertas($id) as $p) {
                if ($p['ip'] === $ip && $cumple($id, $p)) {
                    return [$id, $p];
                }
            }
        }

        return null;
    }

    /** @return Falla */
    private function sinPuerta(int $x, ?int $ip): array
    {
        $n = $this->nombre($x);
        $red = $this->estado[$x]['red'];
        $suya = Ipv4::aEntero($this->estado[$x]['ip']);
        $router = $this->redes->first(fn (ConfiguracionRouter|RedVlan $c, int|string $k) => $this->red->redDe("l{$k}") === $red && $this->red->enRed($suya, $c));

        return $this->falla(
            $x,
            ($ip === null ? "{$n} no puede salir a internet" : 'Están en redes distintas').": {$n} no tiene puerta de enlace, que es la IP de su router.",
            "En la pestaña Red de {$n}, escriba ".($router ? $router->ip_lan : 'la IP de su router').' como puerta de enlace.',
        );
    }

    /**
     * El router no tiene esa red ni a quién pasarle el mensaje.
     *
     * @return Falla
     */
    private function routerSinRuta(int $router, ?int $ip, ?int $destino, int $origen): array
    {
        $r = $this->nombre($router);
        if ($ip === null) {
            return $this->falla(
                $router,
                "{$r} no tiene salida a internet.",
                "Si a {$r} le llega el servicio del proveedor, marque «Su WAN llega al proveedor de internet» en su pestaña Red. Si no, conecte su puerto WAN a otro router.",
            );
        }
        // El router que tiene al destino en una de sus redes.
        $red = $destino === null ? null : $this->estado[$destino]['red'];
        $otro = $red === null ? null : $this->redes
            ->first(fn (ConfiguracionRouter|RedVlan $c, int|string $k) => $c->dispositivo_id !== $router && $this->red->redDe("l{$k}") === $red)?->dispositivo_id;
        $d = $destino === null ? Ipv4::aTexto($ip) : $this->nombre($destino);
        if ($otro === null || $otro === $destino || $otro === $origen) {
            return $this->falla($router, "{$r} no sabe cómo llegar a {$d}.", 'Conecte los dos equipos al mismo router.');
        }
        $o = $this->nombre($otro);
        // Su WAN llega a una red de este router: está detrás de él.
        $redesSuyas = array_map(fn (array $p) => $this->red->redDe($p['nodo']), $this->puertas($router));

        return in_array($this->estado[$otro]['red'], $redesSuyas, true)
            ? $this->falla($router, "{$r} no puede entrar a la red de {$o}, donde está {$d}.", "Es normal: un router no deja entrar desde afuera. La prueba al revés, desde {$d}, sí puede funcionar.")
            : $this->falla($router, "{$d} está en la red de otro router, {$o}, y {$r} no está unido a él.", 'Conecte los dos routers entre sí, o los dos equipos al mismo router.');
    }

    /**
     * El siguiente está en su red según las IP, pero no hay camino hasta él.
     *
     * @param  Puerta  $puerta
     * @return Falla
     */
    private function noAlcanza(int $x, array $puerta, int $ip, ?int $destino, bool $directa): array
    {
        $n = $this->nombre($x);
        $meta = null;
        if ($destino !== null && ($suya = collect($this->puertas($destino))->firstWhere('ip', $ip))) {
            $meta = [$destino, $suya];
        }
        $meta ??= $this->conIp($ip, fn (int $id) => $id !== $x);
        if ($meta === null) {
            return $this->falla($x, "{$n} busca a su router en ".Ipv4::aTexto($ip).', pero nadie tiene esa IP.', "Corrija la puerta de enlace en la pestaña Red de {$n}.");
        }
        [$id, $otra] = $meta;
        $o = $this->nombre($id).($directa ? '' : ', su router');
        $de = $this->red->entradaDe($puerta['nodo']);
        $a = $this->red->entradaDe($otra['nodo']);
        $capa = $this->red->capa();
        $camino = $de && $a ? $capa->camino($de[0], $de[1], $a[1], [$a[0]]) : null;
        if ($camino !== null && $camino['reparar'] !== []) {
            return $this->vlanCortada($puerta, $camino['reparar'][0], $a[1], "{$n} no llega a {$o}");
        }
        // ¿Hay cables hasta él, aunque sea por otra VLAN?
        if ($de && $a && $de[1] !== $a[1] && ($de[0] === $a[0] || $capa->camino($de[0], $de[1], $de[1], [$a[0]]) !== null)) {
            // Lo habitual: uno cambió de VLAN y conserva a mano una IP de su red anterior.
            if ($ajena = $this->ipAjena($id, $otra, $a[1]) ?? $this->ipAjena($x, $puerta, $de[1])) {
                return $ajena;
            }
            $en = fn (int $vlan) => $vlan === Capa2::PREDETERMINADA ? 'sin VLAN' : "en la VLAN {$vlan}";

            return $this->falla(
                $x,
                "{$n} está {$en($de[1])} y {$this->nombre($id)} está {$en($a[1])}: las VLAN los separan.",
                "Deje los dos en la misma VLAN, o ponga la IP de {$n} en automática para que tome la de su VLAN.",
            );
        }

        return $this->falla($x, "No hay cables que unan a {$n} con {$o}.", 'Conéctelos en la topología física, directamente o con un switch.');
    }

    /**
     * La IP de un equipo final no es de la red que su router da en su VLAN.
     *
     * @param  Puerta  $puerta
     * @return Falla|null
     */
    private function ipAjena(int $id, array $puerta, int $vlan): ?array
    {
        if ($this->estado[$id]['clase'] === 'router') {
            return null;
        }
        $red = $this->red->redDe($puerta['nodo']);
        $suyas = $this->redes->filter(fn (ConfiguracionRouter|RedVlan $c, int|string $k) => $this->red->redDe("l{$k}") === $red);
        if ($suyas->isEmpty() || $suyas->contains(fn (ConfiguracionRouter|RedVlan $c) => $this->red->enRed($puerta['ip'], $c))) {
            return null;
        }
        $c = $suyas->first();
        $cidr = Ipv4::aTexto(Ipv4::cidr("{$c->ip_lan}/{$c->prefijo_lan}")['red'])."/{$c->prefijo_lan}";
        $n = $this->nombre($id);
        $lugar = $vlan === Capa2::PREDETERMINADA ? 'no tiene VLAN' : "está en la VLAN {$vlan}";

        return $this->falla(
            $id,
            "{$n} {$lugar}, pero su IP ".Ipv4::aTexto($puerta['ip'])." es de otra red. Ahí se usa la red {$cidr}.",
            "En la pestaña Red de {$n}, ponga la IP en Automática para que reciba una de esa red.",
        );
    }

    /**
     * Los cables llegan, pero un puerto del camino no deja pasar la VLAN.
     *
     * @param  Puerta  $puerta
     * @param  array{0: int, 1: int}  $tramo
     * @return Falla
     */
    private function vlanCortada(array $puerta, array $tramo, int $vlan, string $efecto): array
    {
        $capa = $this->red->capa();
        $corta = $capa->entrada($tramo[0], $vlan) === $vlan ? $tramo[1] : $tramo[0];
        [$antes, $despues, $equipo] = array_map(fn (int $p) => $capa->datos($p)['dispositivo'], [...$tramo, $corta]);
        $nombre = $this->equipos[$equipo]->interfaces()->whereKey($corta)->value('nombre');
        $donde = $this->ve($this->equipos[$equipo]) ? "puerto {$nombre} de {$this->nombre($equipo)}" : "puerto de {$this->nombre($equipo)}";
        $que = $vlan === Capa2::PREDETERMINADA ? 'los equipos sin VLAN' : "la VLAN {$vlan}";
        $letra = $this->estado[$antes]['clase'] === 'router' ? 'l' : 'd';

        return $this->falla(
            $equipo,
            "El {$donde} no deja pasar {$que}: {$efecto}.",
            $this->ve($this->equipos[$equipo])
                ? "En la pestaña Puertos de {$this->nombre($equipo)}, abra el puerto {$nombre}, presione «Cambiar VLAN» o «Asignar VLAN» y deje pasar {$que}."
                : "Pida al encargado de esa área que deje pasar {$que} en ese puerto.",
            [$antes, $despues],
            $this->red->camino($puerta['nodo'], $letra.ServicioRedIp::clave($antes, $vlan)),
        );
    }

    /**
     * @param  array{0: int, 1: ?int}|null  $corte  equipo donde se detiene y hacia cuál iba; por defecto, en el propio equipo
     * @param  list<string>  $nodos  camino que alcanzó a recorrer en el último tramo
     * @return Falla
     */
    private function falla(int $equipo, string $texto, string $solucion, ?array $corte = null, array $nodos = []): array
    {
        return ['texto' => $texto, 'solucion' => $solucion, 'equipo' => $equipo, 'corte' => $corte ?? [$equipo, null], 'nodos' => $nodos];
    }

    /** @return array<string, mixed> */
    private function pasoIp(int $id): array
    {
        $e = $this->estado[$id];
        $ip = Ipv4::aTexto($this->puertas($id)[0]['ip']);

        return $this->paso('bien', "{$this->nombre($id)} está conectado y tiene la IP {$ip}.", match ($e['clase'] === 'router' ? null : $e['origen']) {
            'dhcp' => "Se la dio {$this->nombre($e['servidor_id'])}",
            'estatica' => 'Puesta a mano',
            'fabrica' => 'La que trae de fábrica',
            'apipa' => 'Provisional: ningún router le dio una',
            default => null,
        });
    }

    /** @return array{estado: string, texto: string, detalle: ?string} estado: bien, aviso o mal */
    private function paso(string $estado, string $texto, ?string $detalle = null): array
    {
        return ['estado' => $estado, 'texto' => $texto, 'detalle' => $detalle];
    }

    /**
     * @param  list<array<string, mixed>>  $pasos
     * @param  Falla|null  $falla
     * @param  list<array<string, mixed>>  $tramos
     * @return array<string, mixed>
     */
    private function resultado(Dispositivo $origen, ?Dispositivo $destino, array $pasos, ?array $falla, array $tramos, ?int $ip = null): array
    {
        $extremo = fn (?Dispositivo $d, ?int $ip) => [
            'id' => $d?->id,
            'nombre' => $d ? $d->nombre : 'Internet',
            'icono' => $d?->modelo->tipo->icono,
            'ip' => $ip !== null ? Ipv4::aTexto($ip) : null,
        ];
        if ($falla) {
            $pasos[] = $this->paso('mal', $falla['texto']);
            $tramos[] = ['nodos' => $falla['nodos']];
        }
        $camino = $this->recorrido($tramos) ?: [['id' => $origen->id, 'entra' => null, 'sale' => null]];
        $arreglar = $falla ? $this->equipos->get($falla['equipo']) : null;

        return [
            'llega' => $falla === null,
            'resumen' => $falla['texto'] ?? ($destino ? "{$origen->nombre} y {$destino->nombre} se comunican." : "{$origen->nombre} puede salir a internet."),
            'origen' => $extremo($origen, isset($this->estado[$origen->id]) ? ($this->puertas($origen->id)[0]['ip'] ?? null) : null),
            'destino' => $extremo($destino, $ip),
            'pasos' => $pasos,
            'solucion' => $falla['solucion'] ?? null,
            // Equipo donde se arregla, si quien prueba puede verlo.
            'arreglar' => $arreglar && $this->ve($arreglar) ? ['id' => $arreglar->id, 'nombre' => $arreglar->nombre] : null,
            'camino' => $this->conPuertos($camino),
            'corte' => $falla ? ['en' => $falla['corte'][0], 'hacia' => $falla['corte'][1]] : null,
        ];
    }

    /**
     * Equipos por los que pasa, en orden y sin los pasivos, con el puerto por el que entra y por el que sale.
     *
     * @param  list<array<string, mixed>>  $tramos
     * @return list<array{id: int, entra: ?int, sale: ?int}>
     */
    private function recorrido(array $tramos): array
    {
        $camino = [];
        foreach ($tramos as $t) {
            foreach ($t['nodos'] as $nodo) {
                $puerto = $nodo[0] === 'i' ? (int) substr($nodo, 1) : null;
                $id = $this->red->equipoDe($nodo);
                if ($id === null) {
                    continue;
                }
                $k = count($camino) - 1;
                if ($k < 0) {
                    $camino[] = ['id' => $id, 'entra' => null, 'sale' => $puerto];
                } elseif ($camino[$k]['id'] !== $id) {
                    $camino[] = ['id' => $id, 'entra' => $puerto, 'sale' => null];
                } elseif ($puerto !== null && $puerto !== $camino[$k]['entra']) {
                    $camino[$k]['sale'] = $puerto;
                }
            }
        }

        return $camino;
    }

    /** @return list<array<string, mixed>> */
    private function conPuertos(array $camino): array
    {
        $this->equipos->only(array_column($camino, 'id'))->load('ambiente.piso');
        $puertos = Interfaz::whereKey(array_filter([...array_column($camino, 'entra'), ...array_column($camino, 'sale')]))->pluck('nombre', 'id');

        return array_map(function (array $c) use ($puertos) {
            $d = $this->equipos->get($c['id']);
            $ve = $d !== null && $this->ve($d);

            return [
                'id' => $c['id'],
                'nombre' => $this->nombre($c['id']),
                'icono' => $d?->modelo->tipo->icono,
                'entra' => $ve ? $puertos->get($c['entra']) : null,
                'sale' => $ve ? $puertos->get($c['sale']) : null,
                'piso' => $ve ? ['id' => $d->ambiente->piso_id, 'nombre' => $d->ambiente->piso->nombre] : null,
            ];
        }, $camino);
    }

    private function ve(Dispositivo $d): bool
    {
        return $d->ambiente_id === null || $this->acceso->puedeVer($this->usuario, Ambiente::NIVEL, $d->ambiente_id);
    }

    /** Nombre del equipo; fuera del ámbito de quien prueba, solo su tipo (RN-27). */
    private function nombre(int $id): string
    {
        $d = $this->equipos->get($id);

        return match (true) {
            $d === null => 'un equipo',
            $this->ve($d) => $d->nombre,
            default => "{$d->modelo->tipo->nombre} de otra área",
        };
    }

    /**
     * «SW1, SW2 y R1».
     *
     * @param  list<int>  $ids
     */
    private function lista(array $ids): string
    {
        return collect($ids)->unique()->map(fn (int $id) => $this->nombre($id))->join(', ', ' y ');
    }
}
