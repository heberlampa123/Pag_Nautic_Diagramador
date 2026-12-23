<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class CableadoVerticalTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    private function rack(Ambiente $ambiente, string $nombre): Dispositivo
    {
        return $this->registrarEn($ambiente, $this->modeloDe('Rack', 'APC', "NetShelter {$nombre}", []), ['nombre' => $nombre, 'capacidad_rack_u' => 12]);
    }

    private function switchEn(Dispositivo $rack, string $nombre): Dispositivo
    {
        return $this->registrarEn(Ambiente::findOrFail($rack->ambiente_id), $this->modeloDe('Switch', 'Cisco', "C9200 {$nombre}", [['Te1', 'fibra'], ['Gi1', 'cobre']], 1), [
            'nombre' => $nombre, 'rack_id' => $rack->id, 'posicion_rack_u' => 1,
        ]);
    }

    private function cable(Dispositivo $a, Dispositivo $b, string $tipo, string $puerto): void
    {
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', $tipo)->value('id'), 'tramo' => 'troncal',
            'a' => ['interfaz_id' => $a->interfaces()->where('nombre', $puerto)->value('id'), 'cara' => null],
            'b' => ['interfaz_id' => $b->interfaces()->where('nombre', $puerto)->value('id'), 'cara' => null],
        ])->assertCreated();
    }

    public function test_racks_por_piso_y_cables_entre_racks_de_pisos_distintos(): void
    {
        $shaftPb = $this->ambiente('Shaft PB', 0);
        $shaftP1 = $this->ambiente('Shaft P1', 1);
        $rackPb = $this->rack($shaftPb, 'RK-PB');
        $rackP1 = $this->rack($shaftP1, 'RK-P1');
        $distribucion = $this->switchEn($rackPb, 'SW-DIST');
        $acceso = $this->switchEn($rackP1, 'SW-P1');
        $pc = $this->registrarEn($shaftP1, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['Gi1', 'cobre']]), ['nombre' => 'PC-01']);
        $this->cable($distribucion, $acceso, 'Fibra multimodo', 'Te1');
        // Un equipo fuera de rack no es cableado vertical.
        $this->cable($acceso, $pc, 'UTP', 'Gi1');

        $d = $this->getJson("/api/topologia/edificios/{$shaftPb->piso->edificio_id}/cableado-vertical")->assertOk()->json('data');

        $this->assertSame([['Piso 0', ['RK-PB']], ['Piso 1', ['RK-P1']]], array_map(
            fn ($p) => [$p['nombre'], array_column($p['racks'], 'nombre')],
            $d['pisos'],
        ));
        $this->assertSame(['SW-DIST'], array_column($d['pisos'][0]['racks'][0]['equipos'], 'nombre'));
        $this->assertCount(1, $d['enlaces']);
        $this->assertSame(
            ['a' => $rackPb->id, 'b' => $rackP1->id, 'tipo' => 'Fibra multimodo', 'medio' => 'fibra', 'cables' => 1, 'detalle' => [['a' => 'SW-DIST Te1', 'b' => 'SW-P1 Te1', 'equipo_a' => $distribucion->id, 'equipo_b' => $acceso->id]]],
            collect($d['enlaces'][0])->except('id')->all(),
        );
        $this->assertSame([], $d['externos']);
    }

    public function test_quien_no_ve_el_ambiente_del_rack_no_ve_sus_equipos(): void
    {
        $shaft = $this->ambiente('Shaft PB', 0);
        $this->switchEn($this->rack($shaft, 'RK-PB'), 'SW-DIST');
        $otro = $this->ambiente('Oficina', 1);

        $this->actingAs($this->conRol('Consulta', 'ambiente', $otro->id));
        $rack = $this->getJson("/api/topologia/edificios/{$shaft->piso->edificio_id}/cableado-vertical")->assertOk()->json('data.pisos.0.racks.0');
        $this->assertFalse($rack['visible']);
        $this->assertSame([], $rack['equipos']);
    }

    private function destinos(Ambiente $ambiente, string $tipo): array
    {
        $cable = TipoCable::where('nombre', $tipo)->value('id');

        return $this->getJson("/api/topologia/edificios/{$ambiente->piso->edificio_id}/destinos-cable?tipo_cable_id={$cable}")->assertOk()->json('data');
    }

    public function test_destinos_de_un_cable_por_piso_solo_con_puertos_libres_de_su_medio(): void
    {
        $shaftPb = $this->ambiente('Shaft PB', 0);
        $shaftP1 = $this->ambiente('Shaft P1', 1);
        $distribucion = $this->switchEn($this->rack($shaftPb, 'RK-PB'), 'SW-DIST');
        $acceso = $this->switchEn($this->rack($shaftP1, 'RK-P1'), 'SW-P1');
        $this->registrarEn($shaftP1, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['Gi1', 'cobre']]), ['nombre' => 'PC-01']);

        $fibra = $this->destinos($shaftPb, 'Fibra multimodo');
        $this->assertSame([['Piso 0', 1], ['Piso 1', 1]], array_map(fn ($p) => [$p['nombre'], $p['puertos_libres']], $fibra));
        $this->assertSame('RK-P1', $fibra[1]['grupos'][0]['rack']);
        $this->assertSame(['SW-P1'], array_column($fibra[1]['grupos'][0]['equipos'], 'nombre'));

        // Con cobre también llega a la PC suelta, después del rack.
        $cobre = $this->destinos($shaftPb, 'UTP');
        $this->assertSame(['RK-P1', null], array_column($cobre[1]['grupos'], 'rack'));

        // Ocupado el puerto de fibra, ese piso ya no ofrece destino.
        $this->cable($distribucion, $acceso, 'Fibra multimodo', 'Te1');
        $this->assertSame([0, 0], array_column($this->destinos($shaftPb, 'Fibra multimodo'), 'puertos_libres'));
    }

    public function test_destinos_solo_donde_puede_conectar(): void
    {
        $shaft = $this->ambiente('Shaft PB', 0);
        $this->switchEn($this->rack($shaft, 'RK-PB'), 'SW-DIST');

        $this->actingAs($this->conRol('Consulta'));
        $this->assertSame([], $this->destinos($shaft, 'Fibra multimodo')[0]['grupos']);
    }
}
