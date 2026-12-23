<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Servicios\Ipv6;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** MAC por puerto e IPv6: automática con la red del router y la MAC, o manual sin repetir. */
class MacEIpv6Test extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $oficina;

    private ModeloDispositivo $router;

    private ModeloDispositivo $pc;

    private Dispositivo $r1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->oficina = $this->ambiente('Oficina 413', 4);
        $this->router = $this->modeloDe('Router', 'TP-Link', 'Archer', [['WAN', 'cobre'], ['LAN1', 'cobre'], ['LAN2', 'cobre'], ['LAN3', 'cobre']]);
        $this->pc = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre'], ['eth1', 'cobre']]);
        $this->r1 = $this->registrarEn($this->oficina, $this->router, ['nombre' => 'R1']);
        $this->configurar($this->r1, '192.168.1.1');
    }

    private function configurar(Dispositivo $router, string $lan): void
    {
        $this->putJson("/api/topologia/dispositivos/{$router->id}/router", ['ip_lan' => $lan, 'prefijo_lan' => 24, 'dhcp_activo' => false, 'salida_internet' => false])->assertOk();
    }

    private function redIpv6(Dispositivo $router, ?string $red): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$router->id}/router/ipv6", ['red' => $red]);
    }

    private function pcEn(string $puerto, array $datos = []): Dispositivo
    {
        $pc = $this->registrarEn($this->oficina, $this->pc, $datos);
        $this->cablear($pc, $puerto);

        return $pc;
    }

    private function cablear(Dispositivo $pc, string $puerto): void
    {
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $pc->interfaces()->where('nombre', 'eth0')->value('id')],
            'b' => ['interfaz_id' => $this->r1->interfaces()->where('nombre', $puerto)->value('id')],
        ])->assertCreated();
    }

    private function macPuerto(Dispositivo $d, string $puerto, ?string $mac): TestResponse
    {
        $id = $d->interfaces()->where('nombre', $puerto)->value('id');

        return $this->putJson("/api/dispositivos/{$d->id}/interfaces/{$id}", ['transceptor' => null, 'habilitada' => true, 'direccion_mac' => $mac]);
    }

    private function ipv6(Dispositivo $d, string $modo, ?string $ip = null, ?int $prefijo = null): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$d->id}/ipv6", ['modo' => $modo, 'ip' => $ip, 'prefijo' => $prefijo]);
    }

    public function test_cada_puerto_guarda_su_mac_sin_repetirla_y_se_encuentra_por_ella(): void
    {
        $a = $this->pcEn('LAN1', ['direccion_mac' => '00:1B:54:A7:00:04']);
        $b = $this->pcEn('LAN2');

        $this->macPuerto($a, 'eth0', '00-1b-54-a7-00-05')->assertOk()->assertJsonPath('data.direccion_mac', '00:1B:54:A7:00:05');
        $this->macPuerto($a, 'eth1', '001B54A70005')->assertJsonValidationErrors(['direccion_mac' => 'el puerto eth0']);
        $this->macPuerto($b, 'eth0', '00:1B:54:A7:00:05')->assertJsonValidationErrors(['direccion_mac']);
        $this->macPuerto($b, 'eth0', '00:1B:54:A7:00:04')->assertJsonValidationErrors(['direccion_mac']);
        $this->macPuerto($b, 'eth0', 'zz')->assertJsonValidationErrors(['direccion_mac']);
        // La del equipo suele ser la de uno de sus puertos.
        $this->macPuerto($a, 'eth1', '00:1B:54:A7:00:04')->assertOk();

        $this->getJson("/api/topologia/dispositivos/{$a->id}/ip")->assertJsonPath('data.mac', '00:1B:54:A7:00:05');
        $this->assertSame([$a->id], $this->getJson('/api/dispositivos?buscar=00:1b:54:a7:00:05')->assertOk()->json('data.*.id'));
    }

    public function test_sin_mac_del_puerto_solo_se_usa_la_del_equipo_cuando_es_la_misma(): void
    {
        $ip = fn (Dispositivo $d) => $this->getJson("/api/topologia/dispositivos/{$d->id}/ip")->assertOk()->json('data');
        // Dos puertos: no se sabe de cuál es la MAC del equipo.
        $doble = $this->pcEn('LAN1', ['direccion_mac' => '00:1B:54:A7:00:04']);
        $this->assertSame([null, null, 'eth0'], [$ip($doble)['mac'], $ip($doble)['mac_origen'], $ip($doble)['mac_puerto']['nombre']]);
        // La automática no se bloquea ni se inventa: se muestra la red.
        $this->redIpv6($this->r1, '2001:db8:10::/64')->assertOk();
        $v6 = $this->ipv6($doble, 'auto')->assertOk()->json('data.ipv6');
        $this->assertSame(['sin_mac', null, '2001:db8:10::', []], [$v6['origen'], $v6['ip'], $v6['red'], $v6['alertas']]);

        // La MAC se anota desde ahí mismo.
        $puerto = $ip($doble)['mac_puerto']['id'];
        $anotar = fn (string $mac) => $this->putJson("/api/topologia/dispositivos/{$doble->id}/mac", ['interfaz_id' => $puerto, 'direccion_mac' => $mac]);
        $anotar('zz')->assertJsonValidationErrors(['direccion_mac']);
        $anotar('00-1B-54-A7-00-09')->assertOk()->assertJsonPath('data.mac', '00:1B:54:A7:00:09')->assertJsonPath('data.ipv6.origen', 'auto');
        // El técnico de redes también la anota o corrige, solo en su ámbito y sin editar lo demás del equipo.
        $this->actingAs($this->conRol('Encargado de red', 'ambiente', $doble->ambiente_id));
        $this->assertTrue($ip($doble)['puede_anotar_mac']);
        $anotar('00-1B-54-A7-00-10')->assertOk()->assertJsonPath('data.mac', '00:1B:54:A7:00:10');
        $this->macPuerto($doble, 'eth0', '00:1B:54:A7:00:11')->assertForbidden();
        $otro = $this->ambiente('Otro ambiente', 9);
        foreach ([['Encargado de red', 'ambiente', $otro->id], [self::OPERADOR], ['Consulta'], ['Pasante']] as $rol) {
            $this->actingAs($this->conRol(...$rol));
            $anotar('00-1B-54-A7-00-12')->assertForbidden();
            $this->assertFalse($ip($doble)['puede_anotar_mac'] ?? false);
        }
        $this->actingAs($this->conRol('Administrador del sistema'));

        // Un solo puerto: es la misma.
        $simple = $this->registrarEn($this->oficina, $this->modeloDe('Laptop', 'Dell', 'Simple', [['eth0', 'cobre']]), ['direccion_mac' => '00:1B:54:A7:00:06']);
        $this->cablear($simple, 'LAN2');
        $this->assertSame(['00:1B:54:A7:00:06', 'puerto'], [$ip($simple)['mac'], $ip($simple)['mac_origen']]);

        // El router tiene una MAC base.
        $this->r1->forceFill(['direccion_mac' => '00:1b:54:a7:00:07'])->save();
        $this->assertSame(['00:1B:54:A7:00:07', 'equipo'], [$ip($this->r1)['mac'], $ip($this->r1)['mac_origen']]);
    }

    public function test_ipv6_automatica_con_la_red_del_router_y_la_mac(): void
    {
        $pc = $this->pcEn('LAN1');
        $this->getJson("/api/topologia/dispositivos/{$pc->id}/ip")->assertJsonPath('data.ipv6.origen', 'ninguna');
        $this->ipv6($pc, 'auto')->assertOk()->assertJsonPath('data.ipv6.origen', 'enlace_local')->assertJsonPath('data.ipv6.ip', null);
        $this->macPuerto($pc, 'eth0', '00:1B:54:A7:00:05')->assertOk();
        $this->getJson("/api/topologia/dispositivos/{$pc->id}/ip")
            ->assertJsonPath('data.ipv6.origen', 'enlace_local')->assertJsonPath('data.ipv6.ip', 'fe80::21b:54ff:fea7:5');

        $this->redIpv6($this->r1, '2001:db8:10::5/64')->assertOk()
            ->assertJsonPath('data.router.red_ipv6', '2001:db8:10::')->assertJsonPath('data.router.ipv6_lan', '2001:db8:10::1');
        $this->getJson("/api/topologia/dispositivos/{$pc->id}/ip")
            ->assertJsonPath('data.ipv6.ip', '2001:db8:10:0:21b:54ff:fea7:5')
            ->assertJsonPath('data.ipv6.puerta_enlace', '2001:db8:10::1')
            ->assertJsonPath('data.ipv6.router', 'R1')
            ->assertJsonPath('data.ipv6.alertas', []);

        $this->redIpv6($this->r1, null)->assertOk()->assertJsonPath('data.router.red_ipv6', null);
    }

    public function test_ipv6_manual_no_se_repite_y_avisa_prefijo_o_red_distinta(): void
    {
        $this->redIpv6($this->r1, '2001:db8:10::/64')->assertOk();
        $a = $this->pcEn('LAN1');
        $b = $this->pcEn('LAN2');
        $this->ipv6($a, 'manual', '2001:0DB8:10::0020', 64)->assertOk()->assertJsonPath('data.ipv6.ip', '2001:db8:10::20')->assertJsonPath('data.ipv6.alertas', []);

        $this->ipv6($b, 'manual', '2001:db8:10::20', 64)->assertJsonValidationErrors(['ip' => "ya la usa {$a->nombre}"]);
        $this->ipv6($b, 'manual', '2001:db8:10::1', 64)->assertJsonValidationErrors(['ip' => 'ya la usa R1']);
        foreach (['2001:db8:10::', 'fe80::1', 'ff02::1', '::1', '192.168.1.5', null] as $mala) {
            $this->ipv6($b, 'manual', $mala, 64)->assertJsonValidationErrors(['ip']);
        }
        $this->assertStringContainsString('El prefijo no coincide', $this->ipv6($b, 'manual', '2001:db8:10::21', 48)->assertOk()->json('data.ipv6.alertas.0'));
        $this->assertStringContainsString('fuera de la red de R1', $this->ipv6($b, 'manual', '2001:db8:99::21', 64)->assertOk()->json('data.ipv6.alertas.0'));

        // Fijada sin cable: al conectar se avisa en los dos.
        $c = $this->registrarEn($this->oficina, $this->pc);
        $this->ipv6($c, 'manual', '2001:db8:10::20', 64)->assertOk();
        $this->cablear($c, 'LAN3');
        $this->assertStringContainsString('duplicada', $this->getJson("/api/topologia/dispositivos/{$a->id}/ip")->json('data.ipv6.alertas.0'));
    }

    public function test_valida_la_red_ipv6_del_router_y_el_permiso(): void
    {
        foreach (['2001:db8:10::/48', 'hola', 'fe80::/64', '10.0.0.0/24'] as $mala) {
            $this->redIpv6($this->r1, $mala)->assertJsonValidationErrors(['red']);
        }
        $r2 = $this->registrarEn($this->oficina, $this->router, ['nombre' => 'R2']);
        $this->redIpv6($r2, '2001:db8:10::/64')->assertJsonValidationErrors(['red' => 'Configure primero']);
        $this->configurar($r2, '192.168.2.1');
        $this->redIpv6($r2, '2001:db8:10::/64')->assertOk();
        $this->redIpv6($this->r1, '2001:db8:10::/64')->assertJsonValidationErrors(['red' => 'ya la usa R2']);

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->redIpv6($this->r1, '2001:db8:11::/64')->assertForbidden();
        $this->ipv6($this->r1, 'auto')->assertForbidden();
    }

    public function test_calculos_ipv6(): void
    {
        // Ejemplo del RFC 4291, apéndice A.
        $this->assertSame('fe80::3656:78ff:fe9a:bcde', Ipv6::desdeMac('fe80::', '34:56:78:9a:bc:de'));
        $this->assertTrue(Ipv6::enRed('2001:db8:ab:ff::1', '2001:db8:ab::', 48));
        $this->assertFalse(Ipv6::enRed('2001:db8:ac::1', '2001:db8:ab::', 48));
        $this->assertTrue(Ipv6::enRed('2001:db8::7', '2001:db8::', 125));
        $this->assertFalse(Ipv6::enRed('2001:db8::8', '2001:db8::', 125));
    }
}
