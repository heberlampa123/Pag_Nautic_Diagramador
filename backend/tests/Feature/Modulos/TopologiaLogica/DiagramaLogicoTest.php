<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class DiagramaLogicoTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $oficina;

    private Dispositivo $switch;

    private Dispositivo $router;

    private Dispositivo $pc;

    private Dispositivo $impresora;

    private Vlan $vlan10;

    private Subred $subred10;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->oficina = $this->ambiente('Oficina', 1);
        $sala = $this->ambiente('Sala de servidores', 2);
        $this->switch = $this->registrarEn($this->oficina, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Gi0/3', 'cobre']]), ['nombre' => 'SW-01']);
        $this->router = $this->registrarEn($sala, $this->modeloDe('Router', 'Cisco', 'ISR', [['Gi0/0', 'cobre']]), ['nombre' => 'RT-01']);
        $pcs = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]);
        $this->pc = $this->registrarEn($this->oficina, $pcs, ['nombre' => 'PC-01']);
        $this->impresora = $this->registrarEn($this->oficina, $pcs, ['nombre' => 'PC-02']);
        $patch = $this->registrarEn($this->oficina, $this->modeloDe('Patch panel', 'Panduit', 'PP24', [['1', 'cobre']]), ['nombre' => 'PP-01']);

        $dominio = DominioDireccionamiento::where('por_defecto', true)->sole();
        $this->vlan10 = $dominio->vlans()->create(['numero' => 10, 'nombre' => 'Administrativos']);
        $this->subred10 = $dominio->subredes()->create(['red' => '192.168.10.0/24', 'vlan_id' => $this->vlan10->id, 'puerta_enlace' => '192.168.10.1']);

        // PC-01 –patch panel– Gi0/1 (acceso 10); PC-02 – Gi0/2 (acceso 10); Gi0/3 – router.
        $this->cable($this->pc->interfaces()->value('id'), null, $patch->interfaces()->value('id'), 'frontal');
        $this->cable($patch->interfaces()->value('id'), 'posterior', $this->puerto('Gi0/1'), null);
        $this->cable($this->impresora->interfaces()->value('id'), null, $this->puerto('Gi0/2'), null);
        $this->cable($this->puerto('Gi0/3'), null, $this->router->interfaces()->value('id'), null);
        foreach (['Gi0/1', 'Gi0/2'] as $p) {
            $this->putJson("/api/direccionamiento/dispositivos/{$this->switch->id}/interfaces/{$this->puerto($p)}/vlan", ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan10->id])->assertOk();
        }
        $this->ip($this->router, '192.168.10.1');
        $this->ip($this->pc, '192.168.10.20');
        $this->url = "/api/topologia/ambientes/{$this->oficina->id}/logico";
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

    private function ip(Dispositivo $d, string $direccion): void
    {
        $this->postJson("/api/direccionamiento/dispositivos/{$d->id}/interfaces/{$d->interfaces()->value('id')}/ips", [
            'subred_id' => $this->subred10->id, 'modo' => 'estatica', 'direccion' => $direccion,
        ])->assertCreated();
    }

    public function test_equipos_con_su_ip_manual_sin_zonas_por_vlan_ni_cableado_fisico(): void
    {
        $this->putJson("/api/topologia/dispositivos/{$this->pc->id}/ip", ['modo' => 'estatica', 'ip' => '192.168.10.50'])->assertOk();

        $d = $this->getJson($this->url)->assertOk()->json('data');

        // Sin recuadros por VLAN ni la puerta de enlace de otro ambiente.
        $this->assertArrayNotHasKey('zonas', $d);
        $nodos = collect($d['nodos'])->keyBy('nombre');
        $this->assertSame(['PC-01', 'PC-02', 'SW-01'], $nodos->keys()->all());
        // PC-02 pide IP por DHCP y no hay router que la entregue: se autoasigna una 169.254.x.x (APIPA).
        $this->assertSame('192.168.10.50', $nodos['PC-01']['ip']);
        $this->assertStringStartsWith('169.254.', $nodos['PC-02']['ip']);

        // El modo lógico no trae el cableado físico: solo sus propios enlaces, directos entre equipos.
        $this->assertArrayNotHasKey('enlaces', $d);
        $this->assertSame([], $d['enlaces_logicos']);
    }

    public function test_solo_se_guarda_la_disposicion_con_control_de_version(): void
    {
        $posiciones = [$this->pc->id => ['x' => 10, 'y' => 20]];
        $this->putJson($this->url, ['version' => 0, 'posiciones' => $posiciones])->assertOk()->assertJsonPath('data.version', 1);
        $this->assertSame([10, 20], collect($this->getJson($this->url)->json('data.nodos'))->where('id', $this->pc->id)->map(fn ($n) => [$n['x'], $n['y']])->first());
        $this->putJson($this->url, ['version' => 0, 'posiciones' => []])->assertConflict();

        $this->actingAs($this->conRol('Consulta'));
        $this->getJson($this->url)->assertOk()->assertJsonPath('data.puede_editar', false);
        $this->putJson($this->url, ['version' => 1, 'posiciones' => []])->assertForbidden();
    }
}
