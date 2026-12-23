<?php

namespace App\Modulos\Consultas\Reportes;

use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedIp;
use Illuminate\Http\Request;

/** Direcciones usadas y libres de cada red: la local de cada router y la de sus VLAN (RF-29). */
class ReporteRedes implements Reporte
{
    private const ORIGENES = ['router' => 'Puerta de enlace', 'dhcp' => 'Simulada (DHCP)', 'estatica' => 'Anotada', 'fabrica' => 'De fábrica', 'reservada' => 'Reservada'];

    public function __construct(private ConsultaInventario $inventario, private ServicioRedIp $red) {}

    public function titulo(): string
    {
        return 'Reporte de direcciones IP';
    }

    public function datos(Request $request): array
    {
        $redes = $this->redes($request);

        return ['data' => $redes, 'resumen' => [
            'redes' => count($redes),
            'capacidad' => array_sum(array_column($redes, 'capacidad')),
            'usadas' => array_sum(array_column($redes, 'usadas')),
        ]];
    }

    public function filtros(Request $request): array
    {
        return $this->inventario->textoFiltros($request);
    }

    public function hojas(Request $request): array
    {
        $redes = $this->redes($request);

        return [
            new Hoja('Redes', ['Red', 'VLAN', 'Router', 'Puerta de enlace', 'Rango DHCP', 'Direcciones', 'Usadas', 'Libres', 'Uso %'], count($redes),
                fn () => array_map(fn (array $r) => [
                    $r['red'], $r['vlan'] ? "{$r['vlan']['numero']} {$r['vlan']['nombre']}" : 'Sin VLAN', $r['router']['nombre'], $r['puerta_enlace'],
                    $r['dhcp'] ? "{$r['dhcp']['inicio']} – {$r['dhcp']['fin']}" : 'Sin DHCP',
                    $r['capacidad'], $r['usadas'], $r['capacidad'] - $r['usadas'], (int) round($r['usadas'] * 100 / max($r['capacidad'], 1)),
                ], $redes), ancha: ['Router', 'Rango DHCP']),
            new Hoja('Direcciones usadas', ['Red', 'Dirección', 'Equipo', 'Asignación'], array_sum(array_column($redes, 'usadas')), function () use ($redes) {
                foreach ($redes as $r) {
                    foreach ($r['direcciones'] as $d) {
                        yield [$r['red'], $d['ip'], $d['dispositivo']['nombre'] ?? $d['motivo'], self::ORIGENES[$d['origen']] ?? $d['origen']];
                    }
                }
            }, ancha: ['Equipo']),
        ];
    }

    /** Las de los routers que el usuario ve, con los filtros de búsqueda y lugar. */
    private function redes(Request $request): array
    {
        $routers = $this->inventario->filtrar($request)->pluck('id')->flip();

        return array_values(array_filter($this->red->usoDeRedes(), fn (array $r) => $routers->has($r['router']['id'])));
    }
}
