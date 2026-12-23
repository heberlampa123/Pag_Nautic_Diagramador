<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Prueba de conexión sobre R1 — SW1 — SW2, con los equipos que agrega cada caso. */
class PingTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private ModeloDispositivo $router;

    private ModeloDispositivo $switch;

    private ModeloDispositivo $pc;

    private Dispositivo $r1;

    private Dispositivo $sw1;

    private Dispositivo $sw2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala', 1);
        $this->router = $this->modeloDe('Router', 'Cisco', 'ISR', [['WAN', 'cobre'], ['LAN1', 'cobre'], ['LAN2', 'cobre']]);
        $this->switch = $this->modeloDe('Switch', 'Cisco', 'C1000', [['P1', 'cobre'], ['P2', 'cobre'], ['P3', 'cobre'], ['P4', 'cobre'], ['P5', 'cobre']]);
        $this->pc = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]);
        $this->r1 = $this->registrarEn($this->sala, $this->router, ['nombre' => 'R1']);
        $this->sw1 = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW1']);
        $this->sw2 = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW2']);
        $this->red($this->r1, '192.168.1', true);
        $this->cablear($this->r1, 'LAN1', $this->sw1, 'P1');
        $this->cablear($this->sw1, 'P2', $this->sw2, 'P1');
    }

    private function red(Dispositivo $router, string $red, bool $internet = false): void
    {
        $this->putJson("/api/topologia/dispositivos/{$router->id}/router", [
            'ip_lan' => "{$red}.1", 'prefijo_lan' => 24, 'dhcp_activo' => true, 'dhcp_inicio' => "{$red}.100", 'dhcp_fin' => "{$red}.200", 'salida_internet' => $internet,
        ])->assertOk();
    }

    private function puerto(Dispositivo $d, string $nombre): int
    {
        return $d->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function cablear(Dispositivo $a, string $pa, Dispositivo $b, string $pb): void
    {
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $this->puerto($a, $pa)], 'b' => ['interfaz_id' => $this->puerto($b, $pb)],
        ])->assertCreated();
    }

    private function pcEn(string $nombre, ?Dispositivo $equipo = null, ?string $puerto = null): Dispositivo
    {
        $pc = $this->registrarEn($this->sala, $this->pc, ['nombre' => $nombre]);
        if ($equipo) {
            $this->cablear($pc, 'eth0', $equipo, $puerto);
        }

        return $pc;
    }

    private function estatica(Dispositivo $d, string $ip, ?string $puerta): void
    {
        $this->putJson("/api/topologia/dispositivos/{$d->id}/ip", ['modo' => 'estatica', 'ip' => $ip, 'prefijo' => 24, 'puerta_enlace' => $puerta])->assertOk();
    }

    private function vlan(int $numero, string $nombre): Vlan
    {
        return DominioDireccionamiento::where('por_defecto', true)->sole()->vlans()->create(['numero' => $numero, 'nombre' => $nombre]);
    }

    private function asignar(Dispositivo $pc, Vlan $vlan): void
    {
        $this->putJson("/api/topologia/dispositivos/{$pc->id}/vlan", ['vlan_id' => $vlan->id])->assertOk();
    }

    /** @return array<string, mixed> */
    private function ping(Dispositivo $a, ?Dispositivo $b): array
    {
        return $this->getJson("/api/topologia/dispositivos/{$a->id}/ping".($b ? "?destino={$b->id}" : ''))->assertOk()->json('data');
    }

    private function assertNoLlega(string $texto, array $r, Dispositivo $arreglar): void
    {
        $this->assertFalse($r['llega']);
        $this->assertStringContainsString($texto, $r['resumen']);
        $this->assertNotEmpty($r['solucion']);
        $this->assertSame($arreglar->id, $r['arreglar']['id']);
        $this->assertSame('mal', last($r['pasos'])['estado']);
    }

    public function test_en_la_misma_red_se_comunican_directamente(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw2, 'P2');

        $r = $this->ping($a, $b);

        $this->assertSame([true, 'PC-A y PC-B se comunican.', null], [$r['llega'], $r['resumen'], $r['corte']]);
        $this->assertSame(
            [['PC-A', null, 'eth0'], ['SW1', 'P3', 'P2'], ['SW2', 'P1', 'P2'], ['PC-B', 'eth0', null]],
            array_map(fn (array $c) => [$c['nombre'], $c['entra'], $c['sale']], $r['camino']),
        );
        $this->assertContains('Están en la misma red: se comunican directamente.', array_column($r['pasos'], 'texto'));
    }

    public function test_entre_vlan_pasa_por_el_router(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw2, 'P2');
        $this->asignar($a, $this->vlan(30, 'Laboratorios'));
        $this->asignar($b, $this->vlan(40, 'Cámaras'));

        $r = $this->ping($a, $b);

        $this->assertTrue($r['llega']);
        $this->assertSame(['PC-A', 'SW1', 'R1', 'SW1', 'SW2', 'PC-B'], array_column($r['camino'], 'nombre'));
        $this->assertContains('Están en redes distintas: se comunican a través de R1.', array_column($r['pasos'], 'texto'));
        $this->assertContains('Pasa por SW1 y SW2 · VLAN 40 Cámaras', array_column($r['pasos'], 'detalle'));
    }

    public function test_dice_en_que_puerto_se_corta_la_vlan(): void
    {
        $v30 = $this->vlan(30, 'Laboratorios');
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw2, 'P2');
        $this->asignar($a, $v30);
        $this->asignar($b, $v30);
        $this->estatica($b, '192.168.30.50', '192.168.30.1');
        $this->putJson("/api/direccionamiento/dispositivos/{$this->sw2->id}/interfaces/{$this->puerto($this->sw2, 'P1')}/vlan", ['modo_puerto' => null])->assertOk();

        $r = $this->ping($a, $b);

        $this->assertNoLlega('El puerto P1 de SW2 no deja pasar la VLAN 30', $r, $this->sw2);
        $this->assertSame(['en' => $this->sw1->id, 'hacia' => $this->sw2->id], $r['corte']);
        $this->assertSame(['PC-A', 'SW1'], array_column($r['camino'], 'nombre'));
    }

    public function test_un_equipo_sin_cable_o_sin_ip_se_explica(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $suelta = $this->pcEn('PC-SUELTA');
        $this->assertNoLlega('PC-SUELTA no está conectado', $this->ping($a, $suelta), $suelta);

        $isla = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW-ISLA']);
        $x = $this->pcEn('PC-X', $isla, 'P1');
        $y = $this->pcEn('PC-Y', $isla, 'P2');
        $this->assertNoLlega('PC-X no recibió IP', $this->ping($a, $x), $x);
        $this->assertNoLlega('SW1 no tiene una IP propia', $this->ping($a, $this->sw1), $this->sw1);
        // Con IP provisional, en el mismo switch, sí se ven.
        $this->assertTrue($this->ping($x, $y)['llega']);

        $this->estatica($x, '192.168.1.77', '192.168.1.1');
        $this->assertNoLlega('No hay cables que unan a PC-A con PC-X', $this->ping($a, $x), $a);
    }

    public function test_un_equipo_averiado_o_en_mantenimiento_no_responde_ni_deja_pasar(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw2, 'P2');

        $b->forceFill(['estado' => 'averiado'])->save();
        $this->assertNoLlega('PC-B está averiado: no responde.', $this->ping($a, $b), $b);
        $this->assertNoLlega('PC-B está averiado: no responde.', $this->ping($b, $a), $b);
        $this->assertTrue($this->ping($a, null)['llega']);
        $b->forceFill(['estado' => 'en_uso'])->save();

        // En medio: se corta justo antes de él.
        $this->sw2->forceFill(['estado' => 'en_mantenimiento'])->save();
        $r = $this->ping($a, $b);
        $this->assertNoLlega('SW2 está en mantenimiento y el mensaje tiene que pasar por ese equipo.', $r, $this->sw2);
        $this->assertSame(['en' => $this->sw1->id, 'hacia' => $this->sw2->id], $r['corte']);
        $this->assertSame(['PC-A', 'SW1'], array_column($r['camino'], 'nombre'));

        // Con otro camino, el mensaje lo rodea.
        $sw3 = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW3']);
        $sw4 = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW4']);
        $this->sw2->forceFill(['estado' => 'en_uso'])->save();
        $this->cablear($this->sw1, 'P4', $sw3, 'P1');
        $this->cablear($sw3, 'P2', $sw4, 'P1');
        $this->cablear($sw4, 'P2', $this->sw2, 'P3');
        $this->assertSame(['PC-A', 'SW1', 'SW2', 'PC-B'], array_column($this->ping($a, $b)['camino'], 'nombre'));
        $c = $this->pcEn('PC-C', $sw4, 'P3');
        $sw3->forceFill(['estado' => 'averiado'])->save();
        $this->assertSame(['PC-A', 'SW1', 'SW2', 'SW4', 'PC-C'], array_column($this->ping($a, $c)['camino'], 'nombre'));
    }

    public function test_un_router_averiado_corta_la_salida_a_internet(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw2, 'P2');
        $this->r1->forceFill(['estado' => 'averiado'])->save();

        $r = $this->ping($a, null);
        $this->assertNoLlega('R1 está averiado y el mensaje tiene que pasar por ese equipo.', $r, $this->r1);
        $this->assertSame(['en' => $this->sw1->id, 'hacia' => $this->r1->id], $r['corte']);
        // En su misma red no lo necesitan.
        $this->assertTrue($this->ping($a, $b)['llega']);
    }

    public function test_una_puerta_de_enlace_mal_puesta_se_explica(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw1, 'P4');
        $this->asignar($b, $this->vlan(30, 'Laboratorios'));

        $this->estatica($a, '192.168.1.50', null);
        $r = $this->ping($a, $b);
        $this->assertNoLlega('PC-A no tiene puerta de enlace', $r, $a);
        $this->assertStringContainsString('escriba 192.168.1.1 como', $r['solucion']);

        $this->estatica($a, '192.168.1.50', '192.168.1.9');
        $this->assertNoLlega('nadie tiene esa IP', $this->ping($a, $b), $a);

        $this->estatica($a, '192.168.1.50', '10.0.0.1');
        $this->assertNoLlega('no es de su misma red', $this->ping($a, $b), $a);

        // Con IP de la red de PC-B pero en otra VLAN.
        $this->estatica($a, '192.168.30.50', '192.168.30.1');
        $this->assertNoLlega('PC-A no tiene VLAN, pero su IP 192.168.30.50 es de otra red', $this->ping($a, $b), $a);
    }

    public function test_una_ip_de_la_red_anterior_a_la_vlan_se_explica_en_ese_equipo(): void
    {
        $v30 = $this->vlan(30, 'Laboratorios');
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw1, 'P4');
        $this->asignar($a, $v30);
        $this->asignar($b, $v30);
        $this->estatica($b, '192.168.1.37', '192.168.1.1');

        $r = $this->ping($a, $b);

        // El mensaje llega al router, pero el problema es la IP de PC-B y no el router.
        $this->assertNoLlega('PC-B está en la VLAN 30, pero su IP 192.168.1.37 es de otra red', $r, $b);
        $this->assertSame($b->id, $r['corte']['en']);
        $this->assertSame('R1', last($r['camino'])['nombre']);
    }

    public function test_avisa_cuando_llega_pero_la_respuesta_no_vuelve(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw1, 'P4');
        $this->asignar($b, $this->vlan(30, 'Laboratorios'));
        $this->estatica($b, '192.168.30.50', null);

        $r = $this->ping($a, $b);

        $this->assertNoLlega('PC-B no tiene puerta de enlace', $r, $b);
        $this->assertContains('El mensaje llega, pero la respuesta no vuelve a PC-A.', array_column($r['pasos'], 'texto'));
        $this->assertSame('PC-B', last($r['camino'])['nombre']);
    }

    public function test_desde_un_router_en_cascada_se_sale_pero_no_se_entra(): void
    {
        $r2 = $this->registrarEn($this->sala, $this->router, ['nombre' => 'R2']);
        $this->red($r2, '192.168.2');
        $this->cablear($r2, 'WAN', $this->sw1, 'P5');
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $dentro = $this->pcEn('PC-D', $r2, 'LAN1');

        $r = $this->ping($dentro, $a);
        $this->assertTrue($r['llega']);
        $this->assertSame(['PC-D', 'R2', 'SW1', 'PC-A'], array_column($r['camino'], 'nombre'));
        $this->assertTrue($this->ping($dentro, null)['llega']);
        $this->assertTrue($this->ping($dentro, $this->r1)['llega']);
        $this->assertTrue($this->ping($a, $r2)['llega']);

        $this->assertNoLlega('R1 no puede entrar a la red de R2, donde está PC-D', $this->ping($a, $dentro), $this->r1);

        $r3 = $this->registrarEn($this->sala, $this->router, ['nombre' => 'R3']);
        $this->red($r3, '192.168.3');
        $aparte = $this->pcEn('PC-E', $r3, 'LAN1');
        $this->assertNoLlega('PC-E está en la red de otro router, R3, y R1 no está unido a él', $this->ping($a, $aparte), $this->r1);
    }

    public function test_internet_depende_de_la_salida_del_router(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $r = $this->ping($a, null);
        $this->assertSame([true, 'PC-A puede salir a internet.', 'Internet'], [$r['llega'], $r['resumen'], $r['destino']['nombre']]);
        $this->assertTrue($this->ping($this->r1, null)['llega']);

        $this->red($this->r1, '192.168.1');
        $this->assertNoLlega('R1 no tiene salida a internet', $this->ping($a, null), $this->r1);
        $this->assertNoLlega('R1 no tiene salida a internet', $this->ping($this->r1, null), $this->r1);
    }

    public function test_dos_redes_con_las_mismas_direcciones_no_se_confunden(): void
    {
        $r2 = $this->registrarEn($this->sala, $this->router, ['nombre' => 'R2']);
        $this->red($r2, '192.168.1');
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $b = $this->pcEn('PC-B', $this->sw1, 'P4');
        $otra = $this->pcEn('PC-OTRA', $r2, 'LAN1');
        $this->estatica($otra, $this->ping($a, $b)['destino']['ip'], '192.168.1.1');

        $this->assertNoLlega('contesta PC-B y no PC-OTRA', $this->ping($a, $otra), $otra);
    }

    public function test_busca_destinos_por_nombre_o_ip_y_no_se_prueba_consigo_mismo(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $this->pcEn('PC-B', $this->sw1, 'P4');
        $ip = $this->ping($a, $this->r1)['origen']['ip'];

        foreach ([$ip, 'pc-a'] as $buscar) {
            $this->assertSame([$a->id], array_column($this->getJson("/api/topologia/ping/destinos?buscar={$buscar}")->assertOk()->json('data'), 'id'));
        }
        $this->getJson("/api/topologia/dispositivos/{$a->id}/ping?destino={$a->id}")->assertJsonValidationErrors('destino');
    }

    public function test_solo_prueba_equipos_que_puede_ver_y_no_nombra_los_demas(): void
    {
        $a = $this->pcEn('PC-A', $this->sw1, 'P3');
        $otro = $this->registrarEn($this->ambiente('Oficina', 2), $this->pc, ['nombre' => 'PC-PISO2']);
        $this->cablear($otro, 'eth0', $this->sw1, 'P4');

        $this->actingAs($this->conRol('Consulta', 'ambiente', $otro->ambiente_id));
        $this->getJson("/api/topologia/dispositivos/{$a->id}/ping?destino={$otro->id}")->assertForbidden();
        $this->getJson("/api/topologia/dispositivos/{$otro->id}/ping?destino={$a->id}")->assertForbidden();
        $this->assertSame([], $this->getJson('/api/topologia/ping/destinos?buscar=PC-A')->assertOk()->json('data'));
        $r = $this->ping($otro, null);
        $this->assertTrue($r['llega']);
        $this->assertStringNotContainsString('SW1', json_encode($r));
        $this->assertStringNotContainsString('R1', json_encode($r));
    }
}
