<?php

namespace Database\Seeders;

use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use Illuminate\Database\Seeder;

/**
 * Marcas y modelos comunes, para registrar equipos desde el primer día. Los puertos son los de la ficha del
 * fabricante; no se incluyen los de consola ni USB. Un puerto combinado (RJ45 o SFP) va una sola vez.
 * Solo si no hay modelos: no se pisan los cambios del administrador.
 */
class ModelosSeeder extends Seeder
{
    public function run(): void
    {
        if (ModeloDispositivo::exists()) {
            return;
        }

        foreach ($this->modelos() as [$tipo, $marca, $nombre, $unidades, $puertos]) {
            $tipo = TipoDispositivo::where('nombre', $tipo)->first();
            // El administrador pudo quitar o cambiar de nombre el tipo.
            if (! $tipo) {
                continue;
            }
            $modelo = ModeloDispositivo::create([
                'tipo_dispositivo_id' => $tipo->id,
                'fabricante_id' => Fabricante::firstOrCreate(['nombre' => $marca])->id,
                'nombre' => $nombre,
                'unidades_rack' => $unidades,
            ]);
            $modelo->puertos()->createMany(array_map(fn (int $i, array $p) => [
                'nombre' => $p[0], 'posicion' => $i + 1, 'medio' => $p[1], 'tiene_caras' => $tipo->es_pasivo,
            ], array_keys($puertos), $puertos));
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: ?int, 4: list<array{0: string, 1: string}>}> tipo, marca, modelo, U y puertos */
    private function modelos(): array
    {
        $red = ['eth0', 'cobre'];
        $wifi = ['wlan0', 'inalambrico'];

        return [
            ['PC de escritorio', 'Dell', 'OptiPlex 3080', null, [$red]],
            ['PC de escritorio', 'Genérico', 'PC ensamblada', null, [$red]],
            ['Laptop', 'HP', 'ProBook 450 G8', null, [$red, $wifi]],
            ['Laptop', 'Lenovo', 'ThinkPad E14 Gen 2', null, [$red, $wifi]],
            ['Estación de trabajo', 'HP', 'Z2 Tower G9', null, [$red]],
            ['Impresora', 'HP', 'LaserJet Pro M404dn', null, [$red]],
            ['Impresora', 'Epson', 'EcoTank L3250', null, [$wifi]],
            ['Impresora', 'Epson', 'EcoTank L5290', null, [$red, $wifi]],

            // En los routers el primer puerto es el WAN.
            ['Router', 'Cisco', 'ISR 4331', 1, [...$this->serie('Gi0/0/', 0, 1), ['Gi0/0/2', 'fibra']]],
            ['Router', 'MikroTik', 'hEX RB750Gr3', null, $this->serie('ether', 1, 5)],
            ['Router', 'MikroTik', 'RB3011UiAS-RM', 1, [...$this->serie('ether', 1, 10), ['sfp1', 'fibra']]],
            ['Router', 'TP-Link', 'Archer C6', null, [['WAN', 'cobre'], ...$this->serie('LAN', 1, 4), $wifi]],

            ['Switch', 'Cisco', 'Catalyst 2960X-24TS-L', 1, [...$this->serie('Gi1/0/', 1, 24), ...$this->serie('Gi1/0/', 25, 28, 'fibra')]],
            ['Switch', 'Cisco', 'Catalyst 2960X-48TS-L', 1, [...$this->serie('Gi1/0/', 1, 48), ...$this->serie('Gi1/0/', 49, 52, 'fibra')]],
            ['Switch', 'Cisco', 'Catalyst 9200L-24T-4G', 1, [...$this->serie('Gi1/0/', 1, 24), ...$this->serie('Gi1/1/', 1, 4, 'fibra')]],
            ['Switch', 'Cisco', 'Catalyst 9200L-48T-4G', 1, [...$this->serie('Gi1/0/', 1, 48), ...$this->serie('Gi1/1/', 1, 4, 'fibra')]],
            ['Switch', 'Aruba', '2530-24G', 1, [...$this->serie('', 1, 24), ...$this->serie('', 25, 28, 'fibra')]],
            ['Switch', 'D-Link', 'DGS-1210-28', 1, [...$this->serie('', 1, 24), ...$this->serie('', 25, 28, 'fibra')]],
            ['Switch', 'MikroTik', 'CRS326-24G-2S+RM', 1, [...$this->serie('ether', 1, 24), ...$this->serie('sfp-sfpplus', 1, 2, 'fibra')]],
            ['Switch', 'TP-Link', 'TL-SG1024D', 1, $this->serie('', 1, 24)],
            ['Switch', 'TP-Link', 'TL-SG108', null, $this->serie('', 1, 8)],

            ['Access point', 'Ubiquiti', 'UniFi U6 Pro', null, [$red, $wifi]],
            ['Access point', 'TP-Link', 'EAP225', null, [$red, $wifi]],
            ['Firewall', 'Fortinet', 'FortiGate 60F', null, [...$this->serie('wan', 1, 2), ['dmz', 'cobre'], ...$this->serie('internal', 1, 5), ['a', 'cobre'], ['b', 'cobre']]],

            // Con la tarjeta de red de 4 puertos de 1 Gb y el puerto de administración.
            ['Servidor', 'Dell', 'PowerEdge R740', 2, [...$this->serie('eno', 1, 4), ['iDRAC', 'cobre']]],
            ['Servidor', 'HPE', 'ProLiant DL380 Gen10', 2, [...$this->serie('eno', 1, 4), ['iLO', 'cobre']]],
            ['NAS', 'Synology', 'DS923+', null, $this->serie('LAN', 1, 2)],
            ['NAS', 'Synology', 'RS1221+', 2, $this->serie('LAN', 1, 4)],

            ['Rack', 'Genérico', 'Rack 42U', null, []],
            ['Rack', 'Genérico', 'Rack 24U', null, []],
            ['Gabinete', 'Genérico', 'Gabinete de pared 12U', null, []],
            ['Gabinete', 'Genérico', 'Gabinete de pared 9U', null, []],
            ['Patch panel', 'Genérico', 'Patch panel Cat6 24 puertos', 1, $this->serie('', 1, 24)],
            ['Patch panel', 'Genérico', 'Patch panel Cat6 48 puertos', 2, $this->serie('', 1, 48)],
            ['Distribuidor de fibra (ODF)', 'Genérico', 'ODF 12 LC', 1, $this->serie('', 1, 12, 'fibra')],
            ['Distribuidor de fibra (ODF)', 'Genérico', 'ODF 24 LC', 1, $this->serie('', 1, 24, 'fibra')],
        ];
    }

    /** @return list<array{0: string, 1: string}> */
    private function serie(string $prefijo, int $desde, int $hasta, string $medio = 'cobre'): array
    {
        return array_map(fn (int $n) => [$prefijo.$n, $medio], range($desde, $hasta));
    }
}
