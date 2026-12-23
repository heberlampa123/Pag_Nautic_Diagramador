<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class VlanPuertoTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Dispositivo $switch;

    /** @var array<int, Vlan> */
    private array $vlan = [];

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->switch = $this->registrarEn($this->ambiente('Sala', 1), $this->modeloDe('Switch', 'Cisco', 'C1000', [
            ['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Gi0/3', 'cobre'], ['Con', 'consola'],
        ]), ['nombre' => 'SW-01']);
        $dominio = DominioDireccionamiento::where('por_defecto', true)->sole();
        foreach ([1, 10, 20] as $n) {
            $this->vlan[$n] = $dominio->vlans()->create(['numero' => $n, 'nombre' => "VLAN {$n}"]);
        }
        $this->url = "/api/direccionamiento/dispositivos/{$this->switch->id}";
    }

    private function id(string $nombre): int
    {
        return $this->switch->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function puerto(string $nombre): array
    {
        return collect($this->getJson($this->url)->json('data.interfaces'))->firstWhere('nombre', $nombre);
    }

    public function test_puerto_de_acceso_con_una_vlan(): void
    {
        $this->putJson("{$this->url}/interfaces/{$this->id('Gi0/1')}/vlan", ['modo_puerto' => 'acceso'])
            ->assertJsonValidationErrors(['vlan_acceso_id' => 'Un puerto de acceso lleva una VLAN.']);
        $this->putJson("{$this->url}/interfaces/{$this->id('Gi0/1')}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan[10]->id])->assertOk();

        $p = $this->puerto('Gi0/1');
        $this->assertSame(['acceso', 10, []], [$p['modo_puerto'], $p['vlan_acceso']['numero'], $p['vlans_permitidas']]);
        $this->assertSame(1, $this->vlan[10]->puertosAcceso()->count());
    }

    public function test_troncal_con_vlan_permitidas_y_nativa_del_mismo_dominio(): void
    {
        $url = "{$this->url}/interfaces/{$this->id('Gi0/2')}/vlan";
        $this->putJson($url, ['modo_puerto' => 'troncal', 'vlans' => [], 'vlan_nativa_id' => $this->vlan[1]->id])->assertJsonValidationErrors(['vlans']);
        $this->putJson($url, ['modo_puerto' => 'troncal', 'vlans' => [$this->vlan[10]->id]])->assertJsonValidationErrors(['vlan_nativa_id']);

        $otra = DominioDireccionamiento::create(['nombre' => 'Subsede'])->vlans()->create(['numero' => 30, 'nombre' => 'Otra']);
        $this->putJson($url, ['modo_puerto' => 'troncal', 'vlans' => [$this->vlan[10]->id, $otra->id], 'vlan_nativa_id' => $this->vlan[1]->id])
            ->assertJsonValidationErrors(['vlans' => 'Las VLAN del troncal deben ser del mismo dominio.']);

        $this->putJson($url, ['modo_puerto' => 'troncal', 'vlans' => [$this->vlan[20]->id, $this->vlan[10]->id], 'vlan_nativa_id' => $this->vlan[1]->id])->assertOk();
        $p = $this->puerto('Gi0/2');
        $this->assertSame([10, 20], array_column($p['vlans_permitidas'], 'numero'));
        $this->assertSame(1, $p['vlan_nativa']['numero']);

        // Pasar a acceso limpia el troncal; sin modo queda sin configurar.
        $this->putJson($url, ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan[20]->id])->assertOk();
        $this->assertSame([[], null], [$this->puerto('Gi0/2')['vlans_permitidas'], $this->puerto('Gi0/2')['vlan_nativa']]);
        $this->putJson($url, ['modo_puerto' => null])->assertOk();
        $this->assertNull($this->puerto('Gi0/2')['vlan_acceso']);
    }

    public function test_la_vlan_va_en_la_agregacion_y_no_en_puertos_de_consola(): void
    {
        $this->putJson("{$this->url}/interfaces/{$this->id('Con')}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan[10]->id])
            ->assertJsonValidationErrors(['modo_puerto']);

        $this->postJson("{$this->url}/interfaces", ['tipo_logico' => 'agregacion', 'miembros' => [$this->id('Gi0/1'), $this->id('Gi0/3')]])->assertCreated();
        $this->putJson("{$this->url}/interfaces/{$this->id('Gi0/3')}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan[10]->id])
            ->assertJsonValidationErrors(['modo_puerto' => 'Gi0/3 es parte de Port-channel1: configure la VLAN en la agregación.']);
        $this->putJson("{$this->url}/interfaces/{$this->id('Port-channel1')}/vlan", ['modo_puerto' => 'troncal', 'vlans' => [$this->vlan[10]->id], 'vlan_nativa_id' => $this->vlan[1]->id])
            ->assertOk();
    }
}
