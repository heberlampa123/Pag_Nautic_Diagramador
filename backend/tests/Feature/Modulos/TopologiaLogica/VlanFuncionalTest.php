<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\RedInalambrica;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/**
 * Las VLAN separan la red de verdad: R1 — SW1 — SW2. Cada VLAN tiene su red y su DHCP en R1; un equipo cambia de IP al
 * cambiar de VLAN, y sin la VLAN en el troncal se queda sin red.
 */
class VlanFuncionalTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private ModeloDispositivo $switch;

    private ModeloDispositivo $pc;

    private Dispositivo $r1;

    private Dispositivo $sw1;

    private Dispositivo $sw2;

    private DominioDireccionamiento $dominio;

    private Vlan $v30;

    private Vlan $v40;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala', 1);
        $this->switch = $this->modeloDe('Switch', 'Cisco', 'C1000', [['P1', 'cobre'], ['P2', 'cobre'], ['P3', 'cobre'], ['P4', 'cobre'], ['P5', 'cobre']]);
        $this->pc = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]);
        $this->r1 = $this->registrarEn($this->sala, $this->modeloDe('Router', 'Cisco', 'ISR', [['WAN', 'cobre'], ['LAN1', 'cobre'], ['LAN2', 'cobre']]), ['nombre' => 'R1']);
        $this->sw1 = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW1']);
        $this->sw2 = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW2']);
        $this->putJson("/api/topologia/dispositivos/{$this->r1->id}/router", [
            'ip_lan' => '172.16.0.1', 'prefijo_lan' => 22, 'dhcp_activo' => true, 'dhcp_inicio' => '172.16.1.1', 'dhcp_fin' => '172.16.1.100', 'salida_internet' => true,
        ])->assertOk();
        $this->cablear($this->r1, 'LAN1', $this->sw1, 'P1');
        $this->cablear($this->sw1, 'P2', $this->sw2, 'P1');
        $this->dominio = DominioDireccionamiento::where('por_defecto', true)->sole();
        $this->v30 = $this->dominio->vlans()->create(['numero' => 30, 'nombre' => 'Laboratorios']);
        $this->v40 = $this->dominio->vlans()->create(['numero' => 40, 'nombre' => 'Cámaras']);
    }

    private function puerto(Dispositivo $d, string $nombre): int
    {
        return $d->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function cablear(Dispositivo $a, string $pa, Dispositivo $b, string $pb): int
    {
        return $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $this->puerto($a, $pa)], 'b' => ['interfaz_id' => $this->puerto($b, $pb)],
        ])->assertCreated()->json('data.id');
    }

    private function pcEn(Dispositivo $equipo, string $puerto): Dispositivo
    {
        $pc = $this->registrarEn($this->sala, $this->pc);
        $this->cablear($pc, 'eth0', $equipo, $puerto);

        return $pc;
    }

    private function ip(Dispositivo $d): array
    {
        return $this->getJson("/api/topologia/dispositivos/{$d->id}/ip")->assertOk()->json('data');
    }

    private function plan(Dispositivo $d, ?Vlan $vlan): array
    {
        return $this->getJson("/api/topologia/dispositivos/{$d->id}/vlan/plan?vlan_id={$vlan?->id}")->assertOk()->json('data');
    }

    private function asignar(Dispositivo $d, ?Vlan $vlan): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$d->id}/vlan", ['vlan_id' => $vlan?->id]);
    }

    private function configurar(Dispositivo $d, string $puerto, array $datos): void
    {
        $this->putJson("/api/direccionamiento/dispositivos/{$d->id}/interfaces/{$this->puerto($d, $puerto)}/vlan", $datos)->assertOk();
    }

    public function test_al_asignar_la_vlan_se_prepara_todo_el_camino_y_cambia_la_ip(): void
    {
        $pc = $this->pcEn($this->sw2, 'P2');
        $otra = $this->pcEn($this->sw2, 'P3');
        $this->assertSame(['172.16.1.1', null], [$this->ip($pc)['ip'], $this->ip($pc)['vlan']]);

        // El plan dice todo lo que cambia y no guarda nada.
        $this->assertSame([
            ['equipo' => 'SW2', 'detalle' => 'P2: acceso a la VLAN 30 Laboratorios'],
            ['equipo' => 'SW2', 'detalle' => 'P1: troncal, deja pasar la VLAN 30'],
            ['equipo' => 'SW1', 'detalle' => 'P2: troncal, deja pasar la VLAN 30'],
            ['equipo' => 'SW1', 'detalle' => 'P1: troncal, deja pasar la VLAN 30'],
            ['equipo' => 'R1', 'detalle' => 'red nueva 172.16.30.1/24, entrega de 172.16.30.100 a 172.16.30.200'],
        ], $this->plan($pc, $this->v30)['cambios']);
        $this->assertSame('172.16.1.1', $this->ip($pc)['ip']);

        $ip = $this->asignar($pc, $this->v30)->assertOk()->json('data');
        $this->assertSame(
            ['172.16.30.100', '172.16.30.1', 'R1', true, 30, []],
            [$ip['ip'], $ip['puerta_enlace'], $ip['servidor']['nombre'], $ip['internet'], $ip['vlan']['numero'], $ip['alertas']],
        );
        // Los demás siguen igual: lo que iba sin etiqueta sigue pasando por el troncal.
        $ip = $this->ip($otra);
        $this->assertSame(['172.16.1.2', null, []], [$ip['ip'], $ip['vlan'], $ip['alertas']]);
        // El segundo equipo de la VLAN solo cambia su puerto.
        $this->assertCount(1, $this->plan($otra, $this->v30)['cambios']);
        $this->asignar($otra, $this->v30)->assertOk()->assertJsonPath('data.ip', '172.16.30.101');
        $this->assertSame([], $this->plan($otra, $this->v30)['cambios']);

        // Otra VLAN reutiliza el troncal y no corta la anterior.
        $this->asignar($otra, $this->v40)->assertOk()->assertJsonPath('data.ip', '172.16.40.100');
        $this->assertSame('172.16.30.100', $this->ip($pc)['ip']);

        // Sin VLAN vuelve a la red local.
        $this->asignar($pc, null)->assertOk()->assertJsonPath('data.vlan', null);
        $this->assertStringStartsWith('172.16.1.', $this->ip($pc)['ip']);
    }

    public function test_sin_la_vlan_en_el_troncal_no_hay_red_y_se_repara_desde_el_equipo(): void
    {
        $pc = $this->pcEn($this->sw2, 'P2');
        $this->asignar($pc, $this->v30)->assertOk();
        $this->asignar($this->pcEn($this->sw2, 'P3'), $this->v40)->assertOk();
        $uno = Vlan::where('numero', 1)->sole();

        $this->configurar($this->sw1, 'P2', ['modo_puerto' => 'troncal', 'vlans' => [$this->v40->id], 'vlan_nativa_id' => $uno->id]);

        $ip = $this->ip($pc);
        $this->assertSame(['apipa', false, true], [$ip['origen'], $ip['internet'], $ip['vlan_cortada']]);
        $this->assertSame(['La VLAN 30 Laboratorios no llega a R1: no pasa por el puerto P2 de SW1.'], $ip['alertas']);

        $this->assertCount(1, $this->getJson("/api/topologia/dispositivos/{$pc->id}/vlan/plan?reparar=1")->assertOk()->json('data.cambios'));
        $ip = $this->putJson("/api/topologia/dispositivos/{$pc->id}/vlan", ['reparar' => true])->assertOk()->json('data');
        $this->assertSame(['dhcp', false, []], [$ip['origen'], $ip['vlan_cortada'], $ip['alertas']]);
        $this->assertEqualsCanonicalizing([30, 40], Vlan::whereHas('puertosTroncales', fn ($q) => $q->whereKey($this->puerto($this->sw1, 'P2')))->pluck('numero')->all());
    }

    public function test_avisa_si_la_vlan_no_tiene_red_en_ningun_router(): void
    {
        $pc = $this->pcEn($this->sw1, 'P3');
        $this->configurar($this->sw1, 'P3', ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->v30->id]);

        $ip = $this->ip($pc);
        $this->assertSame(['apipa', true, ['La VLAN 30 Laboratorios no tiene red en ningún router: sus equipos no reciben IP.']], [$ip['origen'], $ip['vlan_cortada'], $ip['alertas']]);

        $this->putJson("/api/topologia/dispositivos/{$pc->id}/vlan", ['reparar' => true])->assertOk()->assertJsonPath('data.ip', '172.16.30.100');
    }

    public function test_un_troncal_que_corta_los_puertos_sin_vlan_se_avisa_y_se_repara(): void
    {
        $pc = $this->pcEn($this->sw2, 'P2');
        $v99 = $this->dominio->vlans()->create(['numero' => 99, 'nombre' => 'Nativa']);
        foreach ([[$this->sw1, 'P2'], [$this->sw2, 'P1']] as [$sw, $p]) {
            $this->configurar($sw, $p, ['modo_puerto' => 'troncal', 'vlans' => [$this->v30->id], 'vlan_nativa_id' => $v99->id]);
        }

        $ip = $this->ip($pc);
        $this->assertSame(['apipa', ['La VLAN 1 (puertos sin VLAN) no llega a R1: no pasa por el puerto P1 de SW2.']], [$ip['origen'], $ip['alertas']]);
        $this->putJson("/api/topologia/dispositivos/{$pc->id}/vlan", ['reparar' => true])->assertOk()->assertJsonPath('data.origen', 'dhcp');
    }

    public function test_la_misma_ip_manual_vale_en_dos_vlan_y_avisa_si_no_es_de_su_red(): void
    {
        $a = $this->pcEn($this->sw1, 'P3');
        $b = $this->pcEn($this->sw1, 'P4');
        $this->asignar($a, $this->v30)->assertOk();
        $fijar = fn (Dispositivo $d) => $this->putJson("/api/topologia/dispositivos/{$d->id}/ip", ['modo' => 'estatica', 'ip' => '172.16.30.50', 'prefijo' => 24, 'puerta_enlace' => '172.16.30.1']);
        $this->assertSame([[], true], [$fijar($a)->assertOk()->json('data.alertas'), $this->ip($a)['internet']]);

        // En la red local es otra red: se puede, pero no tiene conectividad.
        $this->assertStringContainsString('fuera de la red de R1 (172.16.0.0/22)', $fijar($b)->assertOk()->json('data.alertas.0'));
        // En la misma VLAN ya no se puede repetir, tampoco la del router.
        $c = $this->pcEn($this->sw1, 'P5');
        $this->asignar($c, $this->v30)->assertOk();
        $fijar($c)->assertJsonValidationErrors(['ip']);
        $this->putJson("/api/topologia/dispositivos/{$c->id}/ip", ['modo' => 'estatica', 'ip' => '172.16.30.1', 'prefijo' => 24])->assertJsonValidationErrors(['ip' => 'ya la usa R1']);
    }

    public function test_detras_de_un_switch_sin_vlan_los_equipos_toman_la_del_puerto_que_lo_alimenta(): void
    {
        $this->asignar($this->pcEn($this->sw1, 'P3'), $this->v30)->assertOk();
        $this->configurar($this->sw1, 'P2', ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->v30->id]);
        $this->configurar($this->sw2, 'P1', ['modo_puerto' => null]);

        $pc = $this->pcEn($this->sw2, 'P2');
        $ip = $this->ip($pc);
        $this->assertSame([30, '172.16.30.1', []], [$ip['vlan']['numero'], $ip['puerta_enlace'], $ip['alertas']]);

        // Pasar uno a otra VLAN convierte ese enlace en troncal sin cortar a los que ya estaban.
        $vecina = $this->pcEn($this->sw2, 'P3');
        $this->asignar($vecina, $this->v40)->assertOk()->assertJsonPath('data.puerta_enlace', '172.16.40.1');
        $this->assertSame([30, '172.16.30.1'], [$this->ip($pc)['vlan']['numero'], $this->ip($pc)['puerta_enlace']]);
    }

    public function test_la_red_wifi_lleva_a_sus_clientes_a_su_vlan(): void
    {
        $ap = $this->registrarEn($this->sala, $this->modeloDe('Access point', 'Ubiquiti', 'U6', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]), ['nombre' => 'AP1']);
        $this->cablear($ap, 'eth0', $this->sw2, 'P4');
        $laptop = $this->registrarEn($this->sala, $this->modeloDe('Laptop', 'Dell', 'Latitude', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]));
        $this->postJson("/api/topologia/dispositivos/{$ap->id}/wifi/redes", ['ssid' => 'Labs', 'seguridad' => 'abierta', 'banda' => '5', 'vlan_id' => $this->v30->id])->assertCreated();
        $this->putJson("/api/topologia/dispositivos/{$laptop->id}/wifi/conexion", ['red_id' => RedInalambrica::value('id')])->assertOk();

        $ip = $this->ip($laptop);
        $this->assertSame(['apipa', 30, true], [$ip['origen'], $ip['vlan']['numero'], $ip['vlan_cortada']]);
        $this->asignar($laptop, $this->v40)->assertJsonValidationErrors(['vlan_id' => 'Está conectado por Wi-Fi']);

        $this->putJson("/api/topologia/dispositivos/{$laptop->id}/vlan", ['reparar' => true])->assertOk()->assertJsonPath('data.ip', '172.16.30.100');
        // El AP conserva su IP en la red local.
        $this->assertStringStartsWith('172.16.1.', $this->ip($ap)['ip']);
    }

    public function test_pc_directa_al_router_y_red_de_la_vlan_editada_a_mano(): void
    {
        $pc = $this->pcEn($this->r1, 'LAN2');
        $this->asignar($pc, $this->v30)->assertOk()->assertJsonPath('data.ip', '172.16.30.100');

        $url = "/api/topologia/dispositivos/{$this->r1->id}/redes-vlan/{$this->v30->id}";
        $red = ['ip_lan' => '10.0.30.1', 'prefijo_lan' => 24, 'dhcp_activo' => true, 'dhcp_inicio' => '10.0.30.10', 'dhcp_fin' => '10.0.30.20'];
        $this->putJson($url, [...$red, 'ip_lan' => '172.16.2.1', 'dhcp_inicio' => '172.16.2.10', 'dhcp_fin' => '172.16.2.20'])->assertJsonValidationErrors(['ip_lan' => 'Se superpone con la red local de R1']);
        $this->putJson($url, [...$red, 'dhcp_fin' => '10.0.31.20'])->assertJsonValidationErrors(['dhcp_fin']);
        $this->putJson($url, $red)->assertOk()->assertJsonPath('data.router.redes_vlan.0.ip_lan', '10.0.30.1');
        $this->assertSame('10.0.30.10', $this->ip($pc)['ip']);
        $this->putJson("/api/topologia/dispositivos/{$this->r1->id}/router", ['ip_lan' => '10.0.30.5', 'prefijo_lan' => 24, 'dhcp_activo' => false, 'salida_internet' => true])
            ->assertJsonValidationErrors(['ip_lan' => 'Se superpone con la red de la VLAN 30']);

        // En uso no se elimina la VLAN; su red en el router sí, y el equipo se queda sin IP.
        $this->deleteJson("/api/direccionamiento/vlans/{$this->v30->id}")->assertJsonValidationErrors(['vlan']);
        $this->deleteJson($url)->assertNoContent();
        $this->assertSame('apipa', $this->ip($pc)['origen']);
    }

    public function test_usa_la_subred_institucional_de_la_vlan_si_esta_registrada(): void
    {
        $this->postJson('/api/direccionamiento/subredes', [
            'dominio_direccionamiento_id' => $this->dominio->id, 'vlan_id' => $this->v30->id, 'red' => '10.10.30.0/24', 'puerta_enlace' => '10.10.30.1',
            'rangos' => [['ip_inicio' => '10.10.30.50', 'ip_fin' => '10.10.30.90']],
        ])->assertCreated();

        $this->asignar($this->pcEn($this->sw1, 'P3'), $this->v30)->assertOk()->assertJsonPath('data.ip', '10.10.30.50')->assertJsonPath('data.puerta_enlace', '10.10.30.1');
    }

    public function test_lista_los_equipos_de_la_vlan_y_los_marca_en_la_topologia(): void
    {
        $pc = $this->pcEn($this->sw1, 'P3');
        $this->pcEn($this->sw1, 'P4');
        $this->asignar($pc, $this->v30)->assertOk();

        $data = $this->getJson("/api/direccionamiento/vlans/{$this->v30->id}/equipos")->assertOk()->json('data');
        $this->assertSame([['router' => 'R1', 'red' => '172.16.30.0/24', 'puerta_enlace' => '172.16.30.1', 'dhcp' => '172.16.30.100 – 172.16.30.200']], $data['redes']);
        $this->assertSame([[$pc->id, '172.16.30.100']], array_map(fn ($e) => [$e['id'], $e['ip']], $data['equipos']));
        $nodo = collect($this->getJson("/api/topologia/pisos/{$this->sala->piso_id}/fisico")->json('data.nodos'))->firstWhere('id', $pc->id);
        $this->assertSame(30, $nodo['vlan']['numero']);
    }

    public function test_sin_router_queda_separado_sin_dhcp_y_valida_conexion_y_permisos(): void
    {
        $suelta = $this->registrarEn($this->sala, $this->pc);
        $this->asignar($suelta, $this->v30)->assertJsonValidationErrors(['vlan_id' => 'Conecte primero el equipo']);
        $this->asignar($this->sw1, $this->v30)->assertJsonValidationErrors(['vlan_id']);

        $aislado = $this->registrarEn($this->sala, $this->switch, ['nombre' => 'SW-AISLADO']);
        $pc = $this->pcEn($aislado, 'P1');
        $this->assertStringContainsString('No hay un router', $this->plan($pc, $this->v30)['avisos'][0]);
        $this->asignar($pc, $this->v30)->assertOk()->assertJsonPath('data.vlan.numero', 30)->assertJsonPath('data.origen', 'apipa')->assertJsonPath('data.alertas', []);

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->asignar($pc, null)->assertForbidden();
    }

    public function test_no_cambia_nada_si_el_camino_pasa_por_equipos_fuera_de_su_ambito(): void
    {
        $oficina = $this->sala->piso->ambientes()->create(['nombre' => 'Oficina', 'tipo_ambiente_id' => $this->sala->tipo_ambiente_id]);
        $pc = $this->registrarEn($oficina, $this->pc);
        $this->cablear($pc, 'eth0', $this->sw1, 'P3');
        $this->assertSame(['equipo' => 'SW1', 'tipo' => 'switch', 'puerto' => 'P3'], $this->ip($pc)['conectado_a']);

        $this->actingAs($this->conRol('Encargado de red', 'ambiente', $oficina->id));
        $this->asignar($pc, $this->v30)->assertForbidden();
        $this->assertDatabaseMissing('interfaces', ['modo_puerto' => 'acceso']);
        $this->assertDatabaseCount('redes_vlan', 0);
    }
}
