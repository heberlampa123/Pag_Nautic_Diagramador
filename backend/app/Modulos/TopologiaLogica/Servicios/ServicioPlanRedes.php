<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use App\Modulos\TopologiaLogica\Recursos\InterfazRedRecurso;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Plan de redes IP: las subredes registradas, comparadas con lo que hay en los diagramas. El plan no configura nada:
 * las IP las calcula ServicioRedIp y aquí se ve quién usa cada una, cuáles quedan libres y en qué no coincide un router.
 *
 * @phpstan-type Segmento array{desde: int, hasta: int, dhcp: bool}
 */
class ServicioPlanRedes
{
    /** Las IP de un equipo que cuentan: una APIPA no es de ninguna red. */
    private const ORIGENES = ['estatica', 'dhcp', 'fabrica'];

    /** @var array<int, array<string, mixed>> */
    private array $estado = [];

    /** @var Collection<int|string, ConfiguracionRouter|RedVlan> */
    private Collection $locales;

    /** @var Collection<int, Dispositivo> */
    private Collection $equipos;

    public function __construct(private ServicioRedIp $red, private ServicioAccesoInfraestructura $acceso, private ServicioRedesVlan $redes) {}

    /** @return array{redes: list<array<string, mixed>>, sin_plan: list<array<string, mixed>>} */
    public function listar(Usuario $usuario): array
    {
        $this->cargar();
        $subredes = Subred::with(['vlan', 'reservas'])->orderBy('dominio_direccionamiento_id')->orderBy('red')->get();
        $cidrs = $subredes->map(fn (Subred $s) => Ipv4::cidr($s->red));

        return [
            'redes' => $subredes->map(fn (Subred $s) => $this->resumen($s, $usuario))->values()->all(),
            // Redes de routers que nadie registró en el plan.
            'sin_plan' => $this->locales
                ->reject(fn (ConfiguracionRouter|RedVlan $c) => $cidrs->contains(fn (array $s) => self::chocan($s, self::cidrDe($c))))
                ->map(fn (ConfiguracionRouter|RedVlan $c) => [
                    'red' => $this->red->textoRed($c),
                    'puerta_enlace' => $c->ip_lan,
                    'router' => $this->equipo($c->dispositivo_id, $usuario),
                    'vlan' => $c instanceof RedVlan ? InterfazRedRecurso::vlan($c->vlan) : null,
                ])->values()->all(),
        ];
    }

    /** Una red con cada IP ocupada y los tramos libres. @return array<string, mixed> */
    public function detalle(Subred $subred, Usuario $usuario): array
    {
        $this->cargar();
        $cidr = Ipv4::cidr($subred->red);
        $direcciones = array_map(fn (array $d) => [
            'ip' => Ipv4::aTexto($d['ip']), 'origen' => $d['origen'], 'equipo' => $this->equipo($d['dispositivo'], $usuario), 'motivo' => null, 'reserva_id' => null,
        ], $this->ocupadas($cidr));
        foreach ($subred->reservas as $r) {
            $direcciones[] = ['ip' => $r->direccion, 'origen' => 'reservada', 'equipo' => null, 'motivo' => $r->motivo, 'reserva_id' => $r->id];
        }
        usort($direcciones, fn (array $a, array $b) => Ipv4::aEntero($a['ip']) <=> Ipv4::aEntero($b['ip']));

        return $this->resumen($subred, $usuario) + [
            'direcciones' => $direcciones,
            'tramos_libres' => array_map(fn (array $s) => [
                'desde' => Ipv4::aTexto($s['desde']), 'hasta' => Ipv4::aTexto($s['hasta']), 'cantidad' => $s['hasta'] - $s['desde'] + 1, 'dhcp' => $s['dhcp'],
            ], $this->libres($cidr, $this->tomadas($subred, $cidr), $this->rangos($cidr))),
        ];
    }

    /**
     * IP libres en la red donde está conectado el equipo, para anotarle una: primero las que el DHCP no entrega.
     *
     * @return array{red: string, prefijo: int, puerta_enlace: string, libres: list<string>}|null sin router en su red no se sabe cuáles son
     */
    public function libresPara(Dispositivo $dispositivo, int $cuantas = 4): ?array
    {
        $this->cargar();
        $red = $this->estado[$dispositivo->id]['red'] ?? null;
        $local = $red === null ? null : $this->locales
            ->first(fn (ConfiguracionRouter|RedVlan $c, int|string $k) => $c->dispositivo_id !== $dispositivo->id && $this->red->redDe("l{$k}") === $red);
        if ($local === null) {
            return null;
        }
        $cidr = self::cidrDe($local);
        $tomadas = [Ipv4::aEntero($local->ip_lan) => true] + array_fill_keys($this->reservadas(), true);
        foreach ($this->estado as $id => $e) {
            if ($id !== $dispositivo->id && $e['red'] === $red && in_array($e['origen'], self::ORIGENES, true)) {
                $tomadas[Ipv4::aEntero($e['ip'])] = true;
            }
        }
        $rango = $local->dhcp_activo ? $this->red->rango($local) : null;
        $tramos = $this->libres($cidr, array_keys($tomadas), $rango ? [$rango] : []);
        usort($tramos, fn (array $a, array $b) => [$a['dhcp'], $a['desde']] <=> [$b['dhcp'], $b['desde']]);
        $libres = [];
        foreach ($tramos as $t) {
            for ($ip = $t['desde']; $ip <= $t['hasta'] && count($libres) < $cuantas; $ip++) {
                $libres[] = Ipv4::aTexto($ip);
            }
        }

        return ['red' => $this->red->textoRed($local), 'prefijo' => $local->prefijo_lan, 'puerta_enlace' => $local->ip_lan, 'libres' => $libres];
    }

    /**
     * Routers donde quien consulta puede poner la red, con la que tienen ahora en su lugar: la local o la de esa VLAN.
     *
     * @return list<array<string, mixed>>
     */
    public function routersPara(Subred $subred, Usuario $usuario): array
    {
        $this->cargar();
        $vlan = self::vlanDe($subred);

        return $this->equipos->filter(fn (Dispositivo $d) => $d->modelo->tipo->icono === 'router' && $usuario->can('direccionar', $d))
            ->sortBy('nombre', SORT_NATURAL)
            ->map(function (Dispositivo $d) use ($subred, $vlan) {
                $clave = ServicioRedIp::clave($d->id, $vlan?->numero ?? Capa2::PREDETERMINADA);
                $actual = $this->locales->get($clave);
                $nodo = $actual ? $this->red->redDe("l{$clave}") : null;

                return [
                    'id' => $d->id,
                    'nombre' => $d->nombre,
                    'actual' => $actual ? $this->red->textoRed($actual) : null,
                    'equipos' => $nodo === null ? 0 : count(array_filter($this->estado, fn (array $e) => $e['red'] === $nodo && $e['origen'] === 'dhcp')),
                    'ya_la_usa' => $actual !== null && $this->red->textoRed($actual) === $subred->red && in_array($subred->puerta_enlace, [null, $actual->ip_lan], true),
                    'configurado' => $this->locales->has($d->id),
                ];
            })->values()->all();
    }

    /** Pone la red en el router, conservando su puerto WAN, su internet y su DNS. */
    public function usarEnRouter(Subred $subred, Dispositivo $router): void
    {
        $cidr = Ipv4::cidr($subred->red);
        if ($cidr['prefijo'] > 30) {
            $this->rechazar("La red {$subred->red} es muy pequeña para un router.");
        }
        $local = ConfiguracionRouter::firstWhere('dispositivo_id', $router->id);
        $datos = ServicioRedesVlan::propuesta($cidr, Ipv4::aEntero($subred->puerta_enlace) ?? $cidr['red'] + 1);
        if ($vlan = self::vlanDe($subred)) {
            $actual = RedVlan::where('dispositivo_id', $router->id)->where('vlan_id', $vlan->id)->first();
            $this->redes->guardar($router, $vlan, ['dns' => ($actual ?? $local)?->dns] + $datos);
        } else {
            $this->redes->guardarLocal($router, ['dns' => $local?->dns, 'salida_internet' => $local?->salida_internet ?? false] + $datos);
        }
    }

    /** La VLAN 1 es la red sin VLAN. */
    private static function vlanDe(Subred $subred): ?Vlan
    {
        return $subred->vlan && $subred->vlan->numero !== Capa2::PREDETERMINADA ? $subred->vlan : null;
    }

    /** Aparta una IP. Si el DHCP simulado la había entregado, ese equipo recibe otra. */
    public function reservar(Subred $subred, string $direccion, string $motivo): AsignacionIp
    {
        $this->cargar();
        $cidr = Ipv4::cidr($subred->red);
        $ip = Ipv4::aEntero($direccion);
        if (! Ipv4::esAsignable($cidr, $ip)) {
            $this->rechazar("Escriba una IP de la red {$subred->red}.");
        }
        if ($direccion === $subred->puerta_enlace) {
            $this->rechazar("La IP {$direccion} es la puerta de enlace de la red.");
        }
        if ($reserva = $subred->reservas()->where('direccion', $direccion)->first()) {
            $this->rechazar("La IP {$direccion} ya está reservada: {$reserva->motivo}.");
        }
        $usa = collect($this->ocupadas($cidr))->first(fn (array $d) => $d['ip'] === $ip && $d['origen'] !== 'dhcp');
        if ($usa) {
            $this->rechazar("La IP {$direccion} ya la usa {$this->equipos[$usa['dispositivo']]->nombre}.");
        }

        return $subred->asignaciones()->create(['direccion' => $direccion, 'modo' => 'reservada', 'motivo' => $motivo]);
    }

    private function cargar(): void
    {
        $this->estado = $this->red->calcular();
        $this->locales = $this->red->locales()->filter(fn (ConfiguracionRouter|RedVlan $c) => isset($this->estado[$c->dispositivo_id]));
        $this->equipos = Dispositivo::whereKey(array_keys($this->estado))->with('modelo.tipo')->get()->keyBy('id');
    }

    /** @return array<string, mixed> */
    private function resumen(Subred $s, Usuario $usuario): array
    {
        $cidr = Ipv4::cidr($s->red);
        $por = array_count_values(array_column($this->ocupadas($cidr), 'origen'));
        $routers = $this->routersDe($cidr);

        return [
            'id' => $s->id,
            'dominio_direccionamiento_id' => $s->dominio_direccionamiento_id,
            'red' => $s->red,
            'mascara' => Ipv4::mascara($cidr['prefijo']),
            'puerta_enlace' => $s->puerta_enlace,
            'descripcion' => $s->descripcion,
            'vlan' => InterfazRedRecurso::vlan($s->vlan),
            'routers' => $routers->map(fn (ConfiguracionRouter|RedVlan $c) => $this->equipo($c->dispositivo_id, $usuario))->unique()->values()->all(),
            'rangos_dhcp' => array_map(fn (array $r) => ['desde' => Ipv4::aTexto($r[0]), 'hasta' => Ipv4::aTexto($r[1])], $this->rangos($cidr)),
            'uso' => [
                'total' => $total = Ipv4::cantidadAsignable($cidr),
                'anotadas' => $por['estatica'] ?? 0,
                'simuladas' => $por['dhcp'] ?? 0,
                'reservadas' => $s->reservas->count(),
                'libres' => $total - count($this->tomadas($s, $cidr)),
            ],
            // Para llenar la red de un router con un clic.
            'propuesta' => $cidr['prefijo'] >= 8 && $cidr['prefijo'] <= 30
                ? ServicioRedesVlan::propuesta($cidr, Ipv4::aEntero($s->puerta_enlace) ?? $cidr['red'] + 1)
                : null,
            'avisos' => $this->avisos($s, $cidr, $routers, $usuario),
        ];
    }

    /**
     * En qué no coinciden los routers con el plan.
     *
     * @param  Collection<int|string, ConfiguracionRouter|RedVlan>  $routers
     * @return list<string>
     */
    private function avisos(Subred $s, array $cidr, Collection $routers, Usuario $usuario): array
    {
        $avisos = [];
        $delPlan = self::vlanDe($s)?->numero;
        foreach ($routers as $c) {
            $nombre = $this->equipo($c->dispositivo_id, $usuario)['nombre'];
            if ($this->red->textoRed($c) !== $s->red) {
                $avisos[] = "{$nombre} usa la red {$this->red->textoRed($c)} y el plan dice {$s->red}.";
            } elseif ($s->puerta_enlace !== null && $c->ip_lan !== $s->puerta_enlace) {
                $avisos[] = "La puerta de enlace de {$nombre} es {$c->ip_lan} y el plan dice {$s->puerta_enlace}.";
            }
            $suya = $c instanceof RedVlan ? $c->vlan->numero : null;
            if ($suya !== $delPlan) {
                $avisos[] = "{$nombre} la usa ".($suya ? "en la VLAN {$suya}" : 'sin VLAN').' y el plan dice '.($delPlan ? "VLAN {$delPlan}" : 'sin VLAN').'.';
            }
        }
        if ($routers->count() > 1) {
            $nombres = $routers->map(fn (ConfiguracionRouter|RedVlan $c) => $this->equipo($c->dispositivo_id, $usuario)['nombre'])->unique()->values();
            $avisos[] = 'La usan varias redes de '.$nombres->join(', ', ' y ').': cada red necesita sus propias direcciones.';
        }

        return $avisos;
    }

    /** @return Collection<int|string, ConfiguracionRouter|RedVlan> */
    private function routersDe(array $cidr): Collection
    {
        return $this->locales->filter(fn (ConfiguracionRouter|RedVlan $c) => self::chocan($cidr, self::cidrDe($c)));
    }

    /** @return list<array{0: int, 1: int}> */
    private function rangos(array $cidr): array
    {
        return $this->routersDe($cidr)->filter(fn (ConfiguracionRouter|RedVlan $c) => $c->dhcp_activo)
            ->map(fn (ConfiguracionRouter|RedVlan $c) => $this->red->rango($c))->filter()->unique()->sortBy(0)->values()->all();
    }

    /**
     * Quién usa cada IP de la red; si dos equipos tienen la misma, van los dos.
     *
     * @return list<array{ip: int, origen: string, dispositivo: int}>
     */
    private function ocupadas(array $cidr): array
    {
        $dentro = fn (?int $ip) => $ip !== null && $ip >= $cidr['red'] && $ip <= $cidr['difusion'];
        $usadas = [];
        foreach ($this->locales as $c) {
            $ip = Ipv4::aEntero($c->ip_lan);
            if ($dentro($ip)) {
                $usadas[] = ['ip' => $ip, 'origen' => 'router', 'dispositivo' => $c->dispositivo_id];
            }
        }
        foreach ($this->estado as $id => $e) {
            $ip = Ipv4::aEntero($e['ip']);
            if (in_array($e['origen'], self::ORIGENES, true) && $dentro($ip)) {
                $usadas[] = ['ip' => $ip, 'origen' => $e['origen'], 'dispositivo' => $id];
            }
        }

        return $usadas;
    }

    /** IP que no están libres, sin repetir: usadas, reservadas y la puerta de enlace. @return list<int> */
    private function tomadas(Subred $s, array $cidr): array
    {
        $ips = [...array_column($this->ocupadas($cidr), 'ip'), ...$s->reservas->map(fn (AsignacionIp $r) => Ipv4::aEntero($r->direccion))];
        if ($s->puerta_enlace !== null) {
            $ips[] = Ipv4::aEntero($s->puerta_enlace);
        }

        return array_values(array_filter(array_unique($ips), fn (int $ip) => Ipv4::esAsignable($cidr, $ip)));
    }

    /** @return list<int> */
    private function reservadas(): array
    {
        return AsignacionIp::reservas()->pluck('direccion')->map(Ipv4::aEntero(...))->all();
    }

    /**
     * Tramos seguidos de IP libres, separados por si el DHCP las entrega. Se calculan por sus bordes, sin recorrer
     * cada IP: una red /8 tiene 16 millones.
     *
     * @param  list<int>  $tomadas
     * @param  list<array{0: int, 1: int}>  $rangos
     * @return list<Segmento>
     */
    private function libres(array $cidr, array $tomadas, array $rangos): array
    {
        [$desde, $hasta] = Ipv4::asignables($cidr);
        sort($tomadas);
        $tramos = [];
        foreach ([...$tomadas, $hasta + 1] as $ip) {
            if ($ip > $desde && $desde <= $hasta) {
                $tramos[] = [$desde, min($ip - 1, $hasta)];
            }
            $desde = max($desde, $ip + 1);
        }
        $bordes = [];
        foreach ($rangos as [$a, $b]) {
            array_push($bordes, $a, $b + 1);
        }
        sort($bordes);
        $segmentos = [];
        foreach ($tramos as [$a, $b]) {
            foreach ([...array_filter($bordes, fn (int $x) => $x > $a && $x <= $b), $b + 1] as $corte) {
                if ($corte > $a) {
                    $segmentos[] = ['desde' => $a, 'hasta' => $corte - 1, 'dhcp' => collect($rangos)->contains(fn (array $r) => $a >= $r[0] && $a <= $r[1])];
                    $a = $corte;
                }
            }
        }

        return $segmentos;
    }

    /** Fuera del ámbito de quien consulta, solo su tipo (RN-27). @return array{id: ?int, nombre: string} */
    private function equipo(int $id, Usuario $usuario): array
    {
        $d = $this->equipos[$id];

        return $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $d->ambiente_id)
            ? ['id' => $id, 'nombre' => $d->nombre]
            : ['id' => null, 'nombre' => "{$d->modelo->tipo->nombre} de otra área"];
    }

    private static function cidrDe(ConfiguracionRouter|RedVlan $c): array
    {
        return Ipv4::cidr("{$c->ip_lan}/{$c->prefijo_lan}");
    }

    private static function chocan(array $a, array $b): bool
    {
        return $a['red'] <= $b['difusion'] && $b['red'] <= $a['difusion'];
    }

    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['direccion' => $mensaje]);
    }
}
