<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\EnlaceLogico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class EnlacesLogicosTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/topologia/enlaces-logicos';

    private Ambiente $oficina;

    private Ambiente $otroPiso;

    private Dispositivo $switch;

    private Dispositivo $core;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->oficina = $this->ambiente('Oficina', 1);
        $this->otroPiso = $this->ambiente('Cuarto técnico', 2);
        $modelo = $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Te1/1', 'fibra']]);
        $this->switch = $this->registrarEn($this->oficina, $modelo, ['nombre' => 'SW-P1']);
        $this->core = $this->registrarEn($this->otroPiso, $modelo, ['nombre' => 'SW-P2']);
    }

    private function cable(string $nombre): int
    {
        return TipoCable::where('nombre', $nombre)->value('id');
    }

    private function puerto(Dispositivo $d, string $nombre): int
    {
        return $d->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function enlazar(string $a, string $b, string $cable = 'UTP')
    {
        return $this->postJson(self::URL, [
            'tipo_cable_id' => $this->cable($cable), 'a' => $this->puerto($this->switch, $a), 'b' => $this->puerto($this->core, $b),
        ]);
    }

    public function test_enlaza_dos_equipos_de_distintos_pisos_y_lo_muestra_en_el_diagrama_logico(): void
    {
        $id = $this->enlazar('Gi0/1', 'Gi0/2')->assertCreated()
            ->assertJsonPath('data.a.puerto', 'Gi0/1')
            ->assertJsonPath('data.b.dispositivo', 'SW-P2')
            ->assertJsonPath('data.conexion_id', null)
            ->json('data.id');

        $diagrama = $this->getJson("/api/topologia/ambientes/{$this->oficina->id}/logico")->assertOk()->json('data');
        $this->assertSame([[$id, $this->switch->id, $this->core->id, 'UTP']], array_map(
            fn ($e) => [$e['id'], $e['a'], $e['b'], $e['tipo_cable']['nombre']],
            $diagrama['enlaces_logicos'],
        ));
        $this->assertTrue(collect($diagrama['nodos'])->firstWhere('id', $this->core->id)['externo']);
    }

    public function test_el_menu_de_puertos_marca_ocupados_y_de_otro_medio(): void
    {
        $this->enlazar('Gi0/1', 'Gi0/2')->assertCreated();

        $puertos = collect($this->getJson("/api/topologia/dispositivos/{$this->switch->id}/puertos-logicos?tipo_cable_id={$this->cable('UTP')}")
            ->assertOk()->json('data'))->keyBy('nombre');
        $this->assertSame('Enlazado con SW-P2 Gi0/2', $puertos['Gi0/1']['motivo']);
        $this->assertTrue($puertos['Gi0/2']['disponible']);
        $this->assertSame('Puerto de fibra', $puertos['Te1/1']['motivo']);
    }

    public function test_rechaza_puertos_ocupados_incompatibles_o_del_mismo_equipo(): void
    {
        $this->enlazar('Gi0/1', 'Gi0/2')->assertCreated();

        $this->enlazar('Gi0/1', 'Gi0/1')->assertJsonValidationErrors(['a']);
        $this->enlazar('Te1/1', 'Gi0/1')->assertJsonValidationErrors(['a']);
        $this->enlazar('Te1/1', 'Te1/1', 'Fibra multimodo')->assertCreated();
        $this->postJson(self::URL, [
            'tipo_cable_id' => $this->cable('UTP'), 'a' => $this->puerto($this->switch, 'Gi0/2'), 'b' => $this->puerto($this->switch, 'Gi0/2'),
        ])->assertJsonValidationErrors(['b']);
    }

    public function test_apunta_a_la_conexion_fisica_que_ya_une_los_dos_puertos(): void
    {
        $conexion = $this->postJson('/api/conexiones', [
            'tipo_cable_id' => $this->cable('UTP'), 'tramo' => 'troncal',
            'a' => ['interfaz_id' => $this->puerto($this->switch, 'Gi0/2'), 'cara' => null],
            'b' => ['interfaz_id' => $this->puerto($this->core, 'Gi0/1'), 'cara' => null],
        ])->assertCreated()->json('data.id');

        $this->enlazar('Gi0/2', 'Gi0/1')->assertCreated()->assertJsonPath('data.conexion_id', $conexion);
    }

    public function test_se_cambia_el_cable_y_se_elimina(): void
    {
        $id = $this->enlazar('Gi0/1', 'Gi0/2')->json('data.id');

        $this->putJson(self::URL."/{$id}", ['tipo_cable_id' => $this->cable('Fibra multimodo')])->assertJsonValidationErrors(['tipo_cable_id']);
        $this->putJson(self::URL."/{$id}", ['tipo_cable_id' => $this->cable('STP'), 'descripcion' => 'Enlace entre pisos'])
            ->assertOk()
            ->assertJsonPath('data.tipo_cable.nombre', 'STP')
            ->assertJsonPath('data.descripcion', 'Enlace entre pisos');
        $this->deleteJson(self::URL."/{$id}")->assertNoContent();
        $this->assertDatabaseCount('enlaces_logicos', 0);
    }

    public function test_solo_quien_gestiona_el_direccionamiento_de_ambos_equipos(): void
    {
        $id = $this->enlazar('Gi0/1', 'Gi0/2')->json('data.id');

        $this->actingAs($this->conRol('Encargado de red', 'ambiente', $this->oficina->id));
        $this->enlazar('Gi0/2', 'Gi0/1')->assertForbidden();
        $this->deleteJson(self::URL."/{$id}")->assertForbidden();

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->getJson(self::URL."/{$id}")->assertOk();
        $this->putJson(self::URL."/{$id}", ['tipo_cable_id' => $this->cable('STP')])->assertForbidden();
        $this->assertSame(1, EnlaceLogico::count());
    }

    public function test_el_diagrama_logico_guarda_equipos_agregados_de_otros_pisos(): void
    {
        $url = "/api/topologia/ambientes/{$this->oficina->id}/logico";
        $this->putJson($url, ['version' => 0, 'posiciones' => [], 'agregados' => [$this->core->id]])->assertOk();
        $this->putJson($url, ['version' => 1, 'posiciones' => [$this->switch->id => ['x' => 5, 'y' => 6]]])->assertOk();

        $nodo = collect($this->getJson($url)->json('data.nodos'))->firstWhere('id', $this->core->id);
        $this->assertSame([true, true], [$nodo['externo'], $nodo['agregado']]);
    }
}
