<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class InterfacesLogicasTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private Dispositivo $switch;

    private Vlan $vlan10;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->sala = $this->ambiente('Sala de servidores', 1);
        $this->switch = $this->registrarEn($this->sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [
            ['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Gi0/3', 'cobre'], ['Te0/1', 'fibra'],
        ]), ['nombre' => 'SW-01']);
        $this->vlan10 = DominioDireccionamiento::where('por_defecto', true)->sole()->vlans()->create(['numero' => 10, 'nombre' => 'Administrativos']);
        $this->url = "/api/direccionamiento/dispositivos/{$this->switch->id}";
    }

    private function puerto(string $nombre): int
    {
        return $this->switch->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function logica(string $nombre): array
    {
        return collect($this->getJson($this->url)->json('data.interfaces'))->firstWhere('nombre', $nombre);
    }

    public function test_crea_interfaz_de_vlan_subinterfaz_y_loopback_con_nombres_propuestos(): void
    {
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'vlan', 'vlan_id' => $this->vlan10->id])
            ->assertCreated()->assertJsonPath('data.puede_gestionar', true);
        $this->assertSame(10, $this->logica('Vlan10')['vlan']['numero']);

        // Una sola interfaz de VLAN por VLAN en el equipo.
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'vlan', 'vlan_id' => $this->vlan10->id])
            ->assertJsonValidationErrors(['vlan_id' => 'El equipo ya tiene la interfaz Vlan10 para la VLAN 10.']);

        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'subinterfaz', 'vlan_id' => $this->vlan10->id, 'padre_id' => $this->puerto('Gi0/1')])
            ->assertCreated();
        $this->assertSame('Gi0/1', $this->logica('Gi0/1.10')['padre']['nombre']);
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'subinterfaz', 'vlan_id' => $this->vlan10->id])
            ->assertJsonValidationErrors(['padre_id']);

        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'loopback'])->assertCreated();
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'loopback', 'nombre' => 'Loopback0'])
            ->assertJsonValidationErrors(['nombre' => 'El equipo ya tiene una interfaz llamada Loopback0.']);
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'tunel'])->assertJsonValidationErrors(['tipo_logico']);
    }

    public function test_la_agregacion_une_puertos_libres_y_al_eliminarla_quedan_sueltos(): void
    {
        $miembros = [$this->puerto('Gi0/2'), $this->puerto('Gi0/3')];
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'agregacion', 'miembros' => [$miembros[0]]])
            ->assertJsonValidationErrors(['miembros']);
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'agregacion', 'miembros' => $miembros])->assertCreated();

        $po = $this->logica('Port-channel1');
        $this->assertSame(['Gi0/2', 'Gi0/3'], array_column($po['miembros'], 'nombre'));
        $this->assertSame('Port-channel1', $this->logica('Gi0/2')['agregacion']['nombre']);

        // Un puerto no está en dos agregaciones.
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'agregacion', 'miembros' => [$miembros[1], $this->puerto('Gi0/1')]])
            ->assertJsonValidationErrors(['miembros']);

        $this->putJson("{$this->url}/interfaces/{$po['id']}", ['miembros' => [...$miembros, $this->puerto('Gi0/1')]])->assertOk();
        $this->assertCount(3, $this->logica('Port-channel1')['miembros']);

        $this->deleteJson("{$this->url}/interfaces/{$po['id']}")->assertNoContent();
        $this->assertNull($this->logica('Gi0/2')['agregacion']);
        // Un puerto físico no se elimina por aquí.
        $this->deleteJson("{$this->url}/interfaces/{$miembros[0]}")->assertNotFound();
    }

    public function test_una_sola_interfaz_de_gestion_por_equipo(): void
    {
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'vlan', 'vlan_id' => $this->vlan10->id, 'es_gestion' => true])->assertCreated();
        $this->assertTrue($this->logica('Vlan10')['es_gestion']);

        $this->putJson("{$this->url}/interfaces/{$this->puerto('Te0/1')}/gestion", ['es_gestion' => true])->assertOk();
        $this->assertFalse($this->logica('Vlan10')['es_gestion']);
        $this->assertTrue($this->logica('Te0/1')['es_gestion']);
    }

    public function test_fuera_de_su_ambito_o_con_consulta_solo_ve_la_configuracion(): void
    {
        $this->actingAs($this->conRol('Encargado de red', 'ambiente', $this->ambiente('Otra', 2)->id));
        $this->getJson($this->url)->assertOk()->assertJsonPath('data.puede_gestionar', false);
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'loopback'])->assertForbidden();

        $this->actingAs($this->conRol('Consulta'));
        $this->getJson($this->url)->assertOk()->assertJsonPath('data.puede_gestionar', false);
        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'loopback'])->assertForbidden();
    }
}
