<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use SplPriorityQueue;

/**
 * Switches, AP y routers unidos por cables, con la VLAN de cada puerto (802.1Q), sin base de datos.
 *
 * Por un cable viajan tramas sin etiqueta (0) o con el número de su VLAN. Cada puerto las lleva a una VLAN del equipo:
 * - sin configurar: sin etiqueta a la VLAN 1, la de fábrica; en un router o AP pasan además las VLAN de sus redes;
 * - acceso: sin etiqueta a su VLAN;
 * - troncal: cada VLAN permitida con su etiqueta, y sin etiqueta a la nativa.
 */
final class Capa2
{
    public const PREDETERMINADA = 1;

    /** Habilitar un tramo cuesta más que cualquier camino ya habilitado. */
    private const COSTO_REPARAR = 10000;

    /** @var array<int, list<int>> interfaz → interfaces al otro lado de sus cables */
    private array $cables = [];

    /** @var array<int, array{dispositivo: int, config: int, clase: string}> puertos de switch, AP, router (LAN y WAN) y finales */
    private array $puertos = [];

    /** @var array<int, array{modo: ?string, acceso: ?int, nativa: int, permitidas: array<int, true>}> */
    private array $configs = [];

    /** @var array<int, array<int, true>> equipo → VLAN de sus propias redes (router) o de su Wi-Fi (AP) */
    private array $propias = [];

    /** @var array<int, list<int>> equipo → sus puertos que unen */
    private array $porEquipo = [];

    /** @var array<int, ?int> */
    private array $opuestos = [];

    /** @var array<int, array<int, true>> equipo → todos los unidos a él por cable, sin mirar VLAN */
    private array $unidos = [];

    public function cable(int $a, int $b): void
    {
        $this->cables[$a][] = $b;
        $this->cables[$b][] = $a;
    }

    /** @param  'puente'|'router'|'wan'|'cliente'  $clase */
    public function puerto(int $id, int $dispositivo, int $config, string $clase): void
    {
        $this->puertos[$id] = ['dispositivo' => $dispositivo, 'config' => $config, 'clase' => $clase];
        if (self::une($clase)) {
            $this->porEquipo[$dispositivo][] = $id;
        }
    }

    /** @param  list<int>  $permitidas */
    public function configurar(int $config, ?string $modo, ?int $acceso = null, ?int $nativa = null, array $permitidas = []): void
    {
        $this->configs[$config] = [
            'modo' => $modo, 'acceso' => $acceso, 'nativa' => $nativa ?? self::PREDETERMINADA, 'permitidas' => array_fill_keys($permitidas, true),
        ];
    }

    public function agregarPropia(int $dispositivo, int $numero): void
    {
        $this->propias[$dispositivo][$numero] = true;
    }

    /** @return array{modo: ?string, acceso: ?int, nativa: int, permitidas: array<int, true>} */
    public function config(int $puerto): array
    {
        return $this->configs[$this->puertos[$puerto]['config']] ?? ['modo' => null, 'acceso' => null, 'nativa' => self::PREDETERMINADA, 'permitidas' => []];
    }

    /** @return array{dispositivo: int, config: int, clase: string}|null */
    public function datos(int $puerto): ?array
    {
        return $this->puertos[$puerto] ?? null;
    }

    /** @return list<int> VLAN que el puerto deja pasar con etiqueta */
    public function etiquetas(int $puerto): array
    {
        $c = $this->config($puerto);

        return array_keys(match ($c['modo']) {
            'acceso' => [],
            'troncal' => $c['permitidas'],
            default => $this->propias[$this->puertos[$puerto]['dispositivo']] ?? [],
        });
    }

    /** VLAN del equipo a la que va la trama que entra por el puerto; null si la descarta. */
    public function entrada(int $puerto, int $trama): ?int
    {
        if ($trama !== 0) {
            return in_array($trama, $this->etiquetas($puerto), true) ? $trama : null;
        }
        $c = $this->config($puerto);

        return match ($c['modo']) {
            'acceso' => $c['acceso'],
            'troncal' => $c['nativa'],
            default => self::PREDETERMINADA,
        };
    }

    /** Primer equipo que no es patch panel ni otro pasivo al final del cable. */
    public function opuesto(int $puerto): ?int
    {
        if (array_key_exists($puerto, $this->opuestos)) {
            return $this->opuestos[$puerto];
        }
        $vistos = [$puerto => true];
        $pila = $this->cables[$puerto] ?? [];
        while ($pila) {
            $i = array_pop($pila);
            if (isset($vistos[$i])) {
                continue;
            }
            $vistos[$i] = true;
            if (isset($this->puertos[$i])) {
                return $this->opuestos[$puerto] = $i;
            }
            array_push($pila, ...($this->cables[$i] ?? []));
        }

        return $this->opuestos[$puerto] = null;
    }

    /** Puerto del switch, AP o router al que llega el equipo por cable, o null. */
    public function accesoDe(int $puerto): ?int
    {
        $q = $this->opuesto($puerto);

        return $q !== null && self::une($this->puertos[$q]['clase']) ? $q : null;
    }

    /**
     * Camino de la VLAN hasta alguno de los routers, con los menos tramos por habilitar y luego los menos saltos.
     *
     * @param  int  $desde  equipo donde entra
     * @param  int  $actual  VLAN con la que entra (distinta de $vlan detrás de un switch sin VLAN)
     * @param  list<int>  $routers
     * @return array{router: int, reparar: list<array{0: int, 1: int}>}|null reparar: tramos (puerto, puerto) que no la dejan pasar
     */
    public function camino(int $desde, int $actual, int $vlan, array $routers): ?array
    {
        $metas = array_intersect_key(array_flip($routers), $this->unidosA($desde));
        if ($metas === []) {
            return null;
        }
        $inicio = "{$desde}:{$actual}";
        $costo = [$inicio => 0];
        $previo = [];
        $cola = new SplPriorityQueue;
        $cola->insert([$desde, $actual, 0], 0);
        while (! $cola->isEmpty()) {
            [$x, $c, $hasta] = $cola->extract();
            $clave = "{$x}:{$c}";
            if ($hasta > $costo[$clave]) {
                continue;
            }
            if ($c === $vlan && isset($metas[$x])) {
                $reparar = [];
                for ($k = $clave; isset($previo[$k]); $k = $previo[$k][0]) {
                    if ($previo[$k][1] !== null) {
                        array_unshift($reparar, $previo[$k][1]);
                    }
                }

                return ['router' => $x, 'reparar' => $reparar];
            }
            foreach ($this->porEquipo[$x] ?? [] as $p) {
                $q = $this->accesoDe($p);
                if ($q === null || $this->puertos[$q]['dispositivo'] === $x) {
                    continue;
                }
                $y = $this->puertos[$q]['dispositivo'];
                $pasos = [];
                foreach ($this->salida($p, $c) as $trama) {
                    $llega = $this->entrada($q, $trama);
                    if ($llega !== null) {
                        $pasos[] = [$llega, 1, null];
                    }
                }
                if ($c === $vlan && ! in_array($vlan, array_column($pasos, 0), true)) {
                    $pasos[] = [$vlan, self::COSTO_REPARAR, [$p, $q]];
                }
                foreach ($pasos as [$c2, $peso, $tramo]) {
                    $k = "{$y}:{$c2}";
                    if (! isset($costo[$k]) || $hasta + $peso < $costo[$k]) {
                        $costo[$k] = $hasta + $peso;
                        $previo[$k] = [$clave, $tramo];
                        $cola->insert([$y, $c2, $costo[$k]], -$costo[$k]);
                    }
                }
            }
        }

        return null;
    }

    /** @return array<int, true> */
    private function unidosA(int $equipo): array
    {
        if (isset($this->unidos[$equipo])) {
            return $this->unidos[$equipo];
        }
        $vistos = [$equipo => true];
        $pila = [$equipo];
        while ($pila) {
            foreach ($this->porEquipo[array_pop($pila)] ?? [] as $p) {
                $q = $this->accesoDe($p);
                $y = $q === null ? null : $this->puertos[$q]['dispositivo'];
                if ($y !== null && ! isset($vistos[$y])) {
                    $vistos[$y] = true;
                    $pila[] = $y;
                }
            }
        }

        $this->unidos += array_fill_keys(array_keys($vistos), $vistos);

        return $vistos;
    }

    /**
     * Deja pasar la VLAN con etiqueta por el puerto sin cortar lo que ya pasaba: lo que iba sin etiqueta sigue como nativa.
     *
     * @return bool si el puerto cambió
     */
    public function habilitar(int $puerto, int $vlan): bool
    {
        if ($this->entrada($puerto, $vlan) === $vlan) {
            return false;
        }
        $this->configurar($this->puertos[$puerto]['config'], 'troncal', null, $this->entrada($puerto, 0), [...$this->etiquetas($puerto), $vlan]);

        return true;
    }

    /** @return list<int> tramas con las que la VLAN del equipo sale por el puerto */
    private function salida(int $puerto, int $vlan): array
    {
        return array_values(array_filter([0, $vlan], fn (int $trama) => $this->entrada($puerto, $trama) === $vlan));
    }

    private static function une(string $clase): bool
    {
        return $clase === 'puente' || $clase === 'router';
    }
}
