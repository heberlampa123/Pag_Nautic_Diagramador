<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use Illuminate\Support\Collection;

/**
 * IPv6 de cada equipo sobre las mismas redes que arma ServicioRedIp: sin IPv6, automática (SLAAC: la red del
 * router más la MAC del equipo) o manual. DHCPv6 queda para una versión futura.
 */
class ServicioIpv6
{
    /**
     * Agrega a cada equipo su MAC en uso y su IPv6.
     *
     * @param  array<int, array<string, mixed>>  $estado
     * @param  Collection<int, Dispositivo>  $dispositivos
     * @param  Collection<int, Collection<int, object>>  $interfaces
     * @param  Collection<int, ConfiguracionRouter>  $configs
     * @param  array<int|string, list<int>>  $lanes  routers de cada red (sin las de VLAN)
     */
    public function aplicar(array &$estado, Collection $dispositivos, Collection $interfaces, Collection $configs, array $lanes): void
    {
        foreach ($estado as $id => &$e) {
            $d = $dispositivos[$id];
            $e = [...$e, ...$this->mac($d, $e, $interfaces->get($id, collect()))];
            // Con IPv6 en la red del equipo, sin contar la suya propia si es un router.
            $routers = $e['red'] === null ? [] : array_values(array_filter($lanes[$e['red']] ?? [], fn (int $r) => $r !== $id && $configs[$r]->red_ipv6));
            $e['ipv6'] = match ($d->modo_ipv6) {
                'auto' => $this->automatica($e, $routers, $configs),
                'manual' => $this->manual($d, $routers, $configs, $dispositivos),
                default => self::vacia('ninguna'),
            };
        }
        unset($e);
        $this->duplicadas($estado, $dispositivos, $configs, $lanes);
    }

    /**
     * MAC con la que el equipo sale a la red: la del puerto conectado. Si no se anotó, switch, AP y router usan la
     * base del equipo; una PC, laptop o servidor solo si tiene un único puerto, porque ahí cada puerto trae la suya.
     *
     * @return array{mac: ?string, mac_origen: ?string, mac_puerto: ?object}
     */
    private function mac(Dispositivo $d, array $e, Collection $interfaces): array
    {
        $puerto = $e['nodo'] !== null && $e['nodo'][0] === 'i' ? $interfaces->firstWhere('id', (int) substr($e['nodo'], 1)) : null;
        if ($puerto?->direccion_mac) {
            return ['mac' => $puerto->direccion_mac, 'mac_origen' => 'puerto', 'mac_puerto' => $puerto];
        }
        if ($puerto && $e['clase'] === 'cliente') {
            return $interfaces->where('medio', '!=', 'consola')->count() === 1 && $d->direccion_mac
                ? ['mac' => $d->direccion_mac, 'mac_origen' => 'puerto', 'mac_puerto' => $puerto]
                : ['mac' => null, 'mac_origen' => null, 'mac_puerto' => $puerto];
        }

        return ['mac' => $d->direccion_mac, 'mac_origen' => $d->direccion_mac ? 'equipo' : null, 'mac_puerto' => $puerto];
    }

    private function automatica(array $e, array $routers, Collection $configs): array
    {
        if ($e['nodo'] === null) {
            return self::vacia('sin_conexion');
        }
        if ($routers === []) {
            return [
                ...self::vacia('enlace_local'), 'ip' => $e['mac'] ? Ipv6::desdeMac('fe80::', $e['mac']) : null, 'prefijo' => Ipv6::PREFIJO_LAN,
                'alertas' => ['Ningún router de esta red tiene IPv6: solo se comunica dentro de la red.'],
            ];
        }
        $red = $configs[$routers[0]]->red_ipv6;

        // Sin MAC no se inventa la dirección: muchos equipos la eligen al azar. Se sabe la red, no el final.
        return [
            ...self::vacia($e['mac'] ? 'auto' : 'sin_mac'), 'ip' => $e['mac'] ? Ipv6::desdeMac($red, $e['mac']) : null, 'red' => $red,
            'prefijo' => Ipv6::PREFIJO_LAN, 'puerta_enlace' => Ipv6::delRouter($red), 'router_id' => $routers[0],
        ];
    }

    private function manual(Dispositivo $d, array $routers, Collection $configs, Collection $dispositivos): array
    {
        $alertas = [];
        if ($routers !== []) {
            $suyo = collect($routers)->first(fn (int $r) => Ipv6::enRed($d->direccion_ipv6, $configs[$r]->red_ipv6, Ipv6::PREFIJO_LAN));
            if ($suyo === null) {
                $alertas[] = "IPv6 fuera de la red de {$dispositivos[$routers[0]]->nombre} ({$configs[$routers[0]]->red_ipv6}/64): sin conectividad.";
            } elseif ($d->prefijo_ipv6 !== Ipv6::PREFIJO_LAN) {
                $alertas[] = "El prefijo no coincide con el de la red: /{$d->prefijo_ipv6}. {$dispositivos[$suyo]->nombre} usa /64.";
            }
        }
        $puerta = $d->puerta_enlace_ipv6;
        if ($puerta && ! Ipv6::enRed($puerta, 'fe80::', 10) && ! Ipv6::enRed($puerta, $d->direccion_ipv6, $d->prefijo_ipv6)) {
            $alertas[] = 'La puerta de enlace IPv6 no está en la red del equipo.';
        }

        return [...self::vacia('manual'), 'ip' => $d->direccion_ipv6, 'prefijo' => $d->prefijo_ipv6, 'puerta_enlace' => $puerta, 'alertas' => $alertas];
    }

    /** Dos equipos de una red con la misma IPv6: pasa al conectar uno que ya la traía fijada. */
    private function duplicadas(array &$estado, Collection $dispositivos, Collection $configs, array $lanes): void
    {
        $porIp = [];
        foreach ($estado as $id => $e) {
            if ($e['red'] !== null && $e['ipv6']['ip']) {
                $porIp[$e['red'].'|'.$e['ipv6']['ip']][] = $id;
            }
        }
        foreach ($lanes as $n => $routers) {
            foreach ($routers as $r) {
                if ($configs[$r]->red_ipv6) {
                    $porIp[$n.'|'.Ipv6::delRouter($configs[$r]->red_ipv6)][] = $r;
                }
            }
        }
        foreach ($porIp as $clave => $ids) {
            $ids = array_values(array_unique($ids));
            foreach (count($ids) > 1 ? $ids : [] as $id) {
                $otros = implode(', ', array_map(fn (int $x) => $dispositivos[$x]->nombre, array_filter($ids, fn (int $x) => $x !== $id)));
                $estado[$id]['ipv6']['alertas'][] = 'IPv6 '.explode('|', $clave, 2)[1]." duplicada con {$otros}: ninguno de los dos funciona bien.";
            }
        }
    }

    /** @return array<string, mixed> */
    private static function vacia(string $origen): array
    {
        return ['ip' => null, 'red' => null, 'prefijo' => null, 'puerta_enlace' => null, 'origen' => $origen, 'router_id' => null, 'alertas' => []];
    }
}
