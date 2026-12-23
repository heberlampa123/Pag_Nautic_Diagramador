<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class SubredesTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/direccionamiento/subredes';

    private DominioDireccionamiento $institucional;

    private Vlan $vlan10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->institucional = DominioDireccionamiento::where('por_defecto', true)->sole();
        $this->vlan10 = $this->institucional->vlans()->create(['numero' => 10, 'nombre' => 'Administrativos']);
    }

    private function crear(array $datos, ?DominioDireccionamiento $dominio = null): TestResponse
    {
        return $this->postJson(self::URL, $datos + [
            'dominio_direccionamiento_id' => ($dominio ?? $this->institucional)->id, 'rangos' => [],
        ]);
    }

    public function test_registra_la_subred_con_su_vlan_puerta_de_enlace_y_rango_dhcp(): void
    {
        $this->crear([
            'red' => '192.168.10.0/24', 'vlan_id' => $this->vlan10->id, 'puerta_enlace' => '192.168.10.1',
            'rangos' => [['ip_inicio' => '192.168.10.100', 'ip_fin' => '192.168.10.200']],
        ])
            ->assertCreated()
            ->assertJsonPath('data.mascara', '255.255.255.0')
            ->assertJsonPath('data.vlan.numero', 10)
            ->assertJsonPath('data.rangos.0.ip_fin', '192.168.10.200')
            ->assertJsonPath('data.uso', ['total' => 254, 'usadas' => 0, 'dinamicas' => 0, 'en_dhcp' => 101, 'libres' => 152]);

        // Una VLAN puede tener dos subredes.
        $this->crear(['red' => '192.168.11.0/24', 'vlan_id' => $this->vlan10->id])->assertCreated();
        $this->getJson(self::URL.'?vlan_id='.$this->vlan10->id)->assertJsonCount(2, 'data');
    }

    public function test_rechaza_red_mal_escrita_puerta_fuera_y_rangos_invalidos(): void
    {
        $this->crear(['red' => '192.168.10.5/24'])->assertJsonValidationErrors(['red' => 'Use la dirección de red: 192.168.10.0/24.']);
        $this->crear(['red' => '192.168.10.0'])->assertJsonValidationErrors(['red']);
        // RN-09
        $this->crear(['red' => '192.168.10.0/24', 'puerta_enlace' => '192.168.20.1'])->assertJsonValidationErrors(['puerta_enlace']);
        $this->crear(['red' => '192.168.10.0/24', 'puerta_enlace' => '192.168.10.255'])->assertJsonValidationErrors(['puerta_enlace']);
        $this->crear(['red' => '192.168.10.0/24', 'rangos' => [['ip_inicio' => '192.168.10.200', 'ip_fin' => '192.168.11.10']]])
            ->assertJsonValidationErrors(['rangos.0']);
        $this->crear(['red' => '192.168.10.0/24', 'puerta_enlace' => '192.168.10.150', 'rangos' => [['ip_inicio' => '192.168.10.100', 'ip_fin' => '192.168.10.200']]])
            ->assertJsonValidationErrors(['rangos.0' => 'El rango DHCP no puede incluir la puerta de enlace.']);
    }

    public function test_no_se_superponen_en_el_dominio_pero_si_en_otro_dominio(): void
    {
        $this->crear(['red' => '10.0.0.0/16'])->assertCreated();
        // RN-35
        $this->crear(['red' => '10.0.5.0/24'])->assertJsonValidationErrors(['red' => 'Se superpone con la subred 10.0.0.0/16 del mismo dominio.']);

        // RF-51: otro dominio tiene su propio espacio de direcciones.
        $caranavi = DominioDireccionamiento::create(['nombre' => 'Subsede Caranavi']);
        $this->crear(['red' => '10.0.5.0/24'], $caranavi)->assertCreated();
        // La VLAN debe ser del mismo dominio.
        $this->crear(['red' => '10.1.0.0/24', 'vlan_id' => $this->vlan10->id], $caranavi)->assertJsonValidationErrors(['vlan_id']);
    }

    public function test_se_edita_y_elimina_y_consulta_solo_la_ve(): void
    {
        $id = $this->crear(['red' => '172.16.0.0/24'])->json('data.id');
        $this->putJson(self::URL."/{$id}", ['red' => '172.16.0.0/23', 'rangos' => [], 'descripcion' => 'Laboratorios'])
            ->assertOk()->assertJsonPath('data.uso.total', 510);
        $this->deleteJson(self::URL."/{$id}")->assertNoContent();

        $this->actingAs($this->conRol('Consulta'));
        $this->getJson(self::URL)->assertOk();
        $this->crear(['red' => '172.16.0.0/24'])->assertForbidden();
    }
}
