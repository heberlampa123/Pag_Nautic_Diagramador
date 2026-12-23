<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class SugerenciasAlertasTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Dispositivo $switch;

    private Dispositivo $patch;

    private Dispositivo $pc;

    private Vlan $vlan10;

    private Vlan $vlan20;

    private Subred $subred10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $sala = $this->ambiente('Sala', 1);
        $this->switch = $this->registrarEn($sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre']]), ['nombre' => 'SW-01']);
        $this->patch = $this->registrarEn($sala, $this->modeloDe('Patch panel', 'Panduit', 'PP24', [['1', 'cobre']]), ['nombre' => 'PP-01']);
        $this->pc = $this->registrarEn($sala, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-01']);

        $dominio = DominioDireccionamiento::where('por_defecto', true)->sole();
        $this->vlan10 = $dominio->vlans()->create(['numero' => 10, 'nombre' => 'Administrativos']);
        $this->vlan20 = $dominio->vlans()->create(['numero' => 20, 'nombre' => 'Laboratorios']);
        $this->subred10 = $dominio->subredes()->create(['red' => '192.168.10.0/29', 'vlan_id' => $this->vlan10->id, 'puerta_enlace' => '192.168.10.1']);
        $this->subred10->rangos()->create(['ip_inicio' => '192.168.10.2', 'ip_fin' => '192.168.10.3']);
        $dominio->subredes()->create(['red' => '192.168.20.0/24', 'vlan_id' => $this->vlan20->id]);

        // PC –(parcheo)– patch panel –(horizontal)– Gi0/1 del switch, en acceso a la VLAN 10.
        $this->cable($this->pc->interfaces()->value('id'), null, $this->patch->interfaces()->value('id'), 'frontal');
        $this->cable($this->patch->interfaces()->value('id'), 'posterior', $this->puerto('Gi0/1'), null);
        $this->putJson($this->url($this->switch)."/interfaces/{$this->puerto('Gi0/1')}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan10->id])->assertOk();
    }

    private function url(Dispositivo $d): string
    {
        return "/api/direccionamiento/dispositivos/{$d->id}";
    }

    private function puerto(string $nombre): int
    {
        return $this->switch->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function cable(int $a, ?string $caraA, int $b, ?string $caraB): void
    {
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'), 'tramo' => 'parcheo',
            'a' => ['interfaz_id' => $a, 'cara' => $caraA], 'b' => ['interfaz_id' => $b, 'cara' => $caraB],
        ])->assertCreated();
    }

    private function sugerencia(?int $subred = null): array
    {
        $eth0 = $this->pc->interfaces()->value('id');

        return $this->getJson($this->url($this->pc)."/interfaces/{$eth0}/sugerencia".($subred ? "?subred_id={$subred}" : ''))->assertOk()->json('data');
    }

    public function test_sugiere_la_subred_de_la_vlan_del_puerto_del_switch_y_la_primera_ip_libre_fuera_del_dhcp(): void
    {
        $s = $this->sugerencia();
        $this->assertSame([10, '192.168.10.0/29', '192.168.10.4'], [$s['vlan']['numero'], $s['subred']['red'], $s['direccion']]);
        $this->assertStringContainsString('Conectada a SW-01 Gi0/1, VLAN 10', $s['motivo']);

        // .1 es la puerta de enlace, .2 y .3 el DHCP (RN-47); usadas .4 y .5, queda la .6.
        foreach (['192.168.10.4', '192.168.10.5'] as $ip) {
            AsignacionIp::create(['interfaz_id' => $this->puerto('Gi0/2'), 'subred_id' => $this->subred10->id, 'modo' => 'estatica', 'direccion' => $ip]);
        }
        $this->assertSame('192.168.10.6', $this->sugerencia()['direccion']);
        AsignacionIp::create(['interfaz_id' => $this->puerto('Gi0/2'), 'subred_id' => $this->subred10->id, 'modo' => 'estatica', 'direccion' => '192.168.10.6']);
        $this->assertNull($this->sugerencia()['direccion']);

        // Elegida otra subred, la dirección se busca en ella.
        $otra = Subred::where('red', '192.168.20.0/24')->value('id');
        $this->assertSame('192.168.20.1', $this->sugerencia($otra)['direccion']);
    }

    public function test_alerta_ip_de_otra_vlan_y_estatica_dentro_del_dhcp(): void
    {
        $eth0 = $this->pc->interfaces()->value('id');
        $subred20 = Subred::where('red', '192.168.20.0/24')->value('id');
        $this->postJson($this->url($this->pc)."/interfaces/{$eth0}/ips", ['subred_id' => $subred20, 'modo' => 'estatica', 'direccion' => '192.168.20.5'])->assertCreated();

        $alertas = $this->getJson('/api/direccionamiento/alertas?dispositivo_id='.$this->pc->id)->assertOk()->json('data');
        $this->assertSame(['ip_otra_vlan'], array_column($alertas, 'tipo'));
        $this->assertSame('La IP 192.168.20.5 de PC-01 (eth0) es de la VLAN 20, pero la interfaz está en la VLAN 10.', $alertas[0]['mensaje']);

        $this->postJson($this->url($this->switch)."/interfaces/{$this->puerto('Gi0/2')}/ips", ['subred_id' => $this->subred10->id, 'modo' => 'estatica', 'direccion' => '192.168.10.3'])->assertCreated();
        $this->assertContains('ip_en_dhcp', array_column($this->getJson('/api/direccionamiento/alertas')->json('data'), 'tipo'));
    }

    public function test_alerta_enlace_entre_switches_con_vlan_distintas(): void
    {
        $otro = $this->registrarEn($this->ambiente('Piso 2', 2), $this->modeloDe('Switch', 'Cisco', 'C9200', [['Gi0/1', 'cobre']]), ['nombre' => 'SW-02']);
        $remoto = $otro->interfaces()->value('id');
        $this->cable($this->puerto('Gi0/2'), null, $remoto, null);
        $this->putJson($this->url($this->switch)."/interfaces/{$this->puerto('Gi0/2')}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan10->id])->assertOk();
        $this->putJson($this->url($otro)."/interfaces/{$remoto}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan20->id])->assertOk();

        $alertas = $this->getJson('/api/direccionamiento/alertas')->json('data');
        $this->assertSame(['El enlace entre SW-01 Gi0/2 y SW-02 Gi0/1 están en VLAN de acceso distintas.'], array_column($alertas, 'mensaje'));

        $this->putJson($this->url($otro)."/interfaces/{$remoto}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan10->id])->assertOk();
        $this->assertSame([], $this->getJson('/api/direccionamiento/alertas')->json('data'));
    }
}
