<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaLogica\Modelos\RedInalambrica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class WifiTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $pasillo;

    private Ambiente $oficina;

    private Dispositivo $ap;

    private Dispositivo $laptop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->pasillo = $this->ambiente('Pasillo', 4);
        $this->oficina = $this->pasillo->piso->ambientes()->create(['nombre' => 'Oficina 413', 'tipo_ambiente_id' => $this->pasillo->tipo_ambiente_id]);
        $this->ap = $this->registrarEn($this->pasillo, $this->modeloDe('Access point', 'Ubiquiti', 'U6', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]), ['nombre' => 'AP-P4']);
        $this->laptop = $this->registrarEn($this->oficina, $this->modeloDe('Laptop', 'Dell', 'Latitude', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]), ['nombre' => 'LAP-413']);
    }

    private function crearRed(array $cambios = [])
    {
        return $this->postJson("/api/topologia/dispositivos/{$this->ap->id}/wifi/redes", array_merge([
            'ssid' => 'UTIC', 'seguridad' => 'wpa2', 'clave' => 'secreta123', 'banda' => '5', 'canal' => 36,
        ], $cambios));
    }

    private function conectar(?string $clave, ?Dispositivo $cliente = null)
    {
        $cliente ??= $this->laptop;

        return $this->putJson("/api/topologia/dispositivos/{$cliente->id}/wifi/conexion", [
            'red_id' => RedInalambrica::value('id'), 'clave' => $clave,
        ]);
    }

    public function test_el_ap_configura_una_red_y_la_laptop_se_conecta_con_la_clave(): void
    {
        $this->crearRed()->assertCreated()
            ->assertJsonPath('data.emisor', true)
            ->assertJsonPath('data.redes.0.ssid', 'UTIC')
            ->assertJsonPath('data.redes.0.tiene_clave', true)
            ->assertJsonMissingPath('data.redes.0.clave');
        $this->assertNotSame('secreta123', RedInalambrica::query()->toBase()->value('clave'));

        $this->getJson("/api/topologia/dispositivos/{$this->laptop->id}/wifi")->assertOk()
            ->assertJsonPath('data.cliente', true)
            ->assertJsonPath('data.disponibles.0.ssid', 'UTIC');
        $this->conectar('otra-clave')->assertJsonValidationErrors(['clave' => 'Clave incorrecta.']);
        $this->conectar('secreta123')->assertOk()
            ->assertJsonPath('data.conexion.red.ssid', 'UTIC')
            ->assertJsonPath('data.conexion.interfaz', 'wlan0');

        $piso = $this->getJson("/api/topologia/pisos/{$this->pasillo->piso_id}/fisico")->assertOk()->json('data.inalambricos');
        $this->assertSame([[$this->ap->id, $this->laptop->id, 'UTIC']], array_map(fn ($e) => [$e['ap_id'], $e['cliente_id'], $e['ssid']], $piso));

        $logico = $this->getJson("/api/topologia/ambientes/{$this->oficina->id}/logico")->assertOk()->json('data');
        $this->assertCount(1, $logico['inalambricos']);
        $this->assertTrue(collect($logico['nodos'])->firstWhere('id', $this->ap->id)['externo']);
    }

    public function test_cambiar_la_clave_desconecta_a_los_clientes(): void
    {
        $this->crearRed()->assertCreated();
        $this->conectar('secreta123')->assertOk();
        $red = RedInalambrica::first();

        $this->putJson("/api/topologia/redes-inalambricas/{$red->id}", ['ssid' => 'UTIC-2', 'seguridad' => 'wpa2', 'banda' => '5'])
            ->assertOk()->assertJsonPath('data.redes.0.clientes', 1);
        $this->putJson("/api/topologia/redes-inalambricas/{$red->id}", ['ssid' => 'UTIC-2', 'seguridad' => 'wpa2', 'clave' => 'nuevaclave1', 'banda' => '5'])
            ->assertOk()->assertJsonPath('data.redes.0.clientes', 0);
        $this->getJson("/api/topologia/redes-inalambricas/{$red->id}/clave")->assertOk()->assertJsonPath('data.clave', 'nuevaclave1');
    }

    public function test_rechaza_equipos_sin_wifi_de_otro_piso_o_redes_mal_configuradas(): void
    {
        $this->crearRed(['clave' => null])->assertJsonValidationErrors(['clave']);
        $this->crearRed(['clave' => 'corta'])->assertJsonValidationErrors(['clave']);
        $this->crearRed()->assertCreated();
        $this->crearRed()->assertJsonValidationErrors(['ssid']);

        $pc = $this->registrarEn($this->oficina, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]));
        $this->conectar('secreta123', $pc)->assertJsonValidationErrors(['red_id']);
        $lejos = $this->registrarEn($this->ambiente('Aula', 2), $this->laptop->modelo);
        $this->conectar('secreta123', $lejos)->assertJsonValidationErrors(['red_id']);

        $switch = $this->registrarEn($this->pasillo, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre']]));
        $this->postJson("/api/topologia/dispositivos/{$switch->id}/wifi/redes", ['ssid' => 'X', 'seguridad' => 'abierta', 'banda' => '2.4'])
            ->assertJsonValidationErrors(['ssid']);
    }

    public function test_solo_quien_cablea_configura_y_conecta(): void
    {
        $this->crearRed()->assertCreated();

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->getJson("/api/topologia/dispositivos/{$this->ap->id}/wifi")->assertOk()->assertJsonPath('data.puede_configurar', false);
        $this->crearRed(['ssid' => 'Otra'])->assertForbidden();
        $this->conectar('secreta123')->assertForbidden();

        $this->actingAs($this->conRol('Encargado de red'));
        $this->conectar('secreta123')->assertOk();
        $this->deleteJson("/api/topologia/dispositivos/{$this->laptop->id}/wifi/conexion")->assertOk()->assertJsonPath('data.conexion', null);
    }
}
