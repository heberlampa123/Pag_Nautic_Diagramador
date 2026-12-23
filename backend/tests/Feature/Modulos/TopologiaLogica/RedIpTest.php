<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\RedInalambrica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** IP como en una red real: DHCP del router según lo cableado, APIPA, estáticas, dos routers y cascada. */
class RedIpTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $oficinaA;

    private Ambiente $oficinaB;

    private ModeloDispositivo $router;

    private ModeloDispositivo $switch;

    private ModeloDispositivo $pc;

    private Dispositivo $r1;

    private Dispositivo $sw1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->oficinaA = $this->ambiente('Oficina 413', 4);
        $this->oficinaB = $this->oficinaA->piso->ambientes()->create(['nombre' => 'Oficina 415', 'tipo_ambiente_id' => $this->oficinaA->tipo_ambiente_id]);
        $this->router = $this->modeloDe('Router', 'TP-Link', 'Archer', [['WAN', 'cobre'], ['LAN1', 'cobre'], ['LAN2', 'cobre'], ['LAN3', 'cobre']]);
        $this->switch = $this->modeloDe('Switch', 'Cisco', 'C1000', [['P1', 'cobre'], ['P2', 'cobre'], ['P3', 'cobre'], ['P4', 'cobre'], ['P5', 'cobre']]);
        $this->pc = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]);
        $this->r1 = $this->registrarEn($this->oficinaA, $this->router, ['nombre' => 'R1']);
        $this->sw1 = $this->registrarEn($this->oficinaA, $this->switch, ['nombre' => 'SW1']);
        $this->configurar($this->r1, '192.168.1.1', '192.168.1.100', '192.168.1.110', ['salida_internet' => true]);
        $this->cablear($this->r1, 'LAN1', $this->sw1, 'P1');
    }

    private function configurar(Dispositivo $router, string $lan, ?string $inicio, ?string $fin, array $extra = []): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$router->id}/router", array_merge([
            'ip_lan' => $lan, 'prefijo_lan' => 24, 'dhcp_activo' => $inicio !== null,
            'dhcp_inicio' => $inicio, 'dhcp_fin' => $fin, 'salida_internet' => false,
        ], $extra));
    }

    private function cablear(Dispositivo $a, string $pa, Dispositivo $b, string $pb): int
    {
        return $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $a->interfaces()->where('nombre', $pa)->value('id')],
            'b' => ['interfaz_id' => $b->interfaces()->where('nombre', $pb)->value('id')],
        ])->assertCreated()->json('data.id');
    }

    private function pcEn(Dispositivo $equipo, string $puerto, ?Ambiente $ambiente = null): Dispositivo
    {
        $pc = $this->registrarEn($ambiente ?? $this->oficinaA, $this->pc);
        $this->cablear($pc, 'eth0', $equipo, $puerto);

        return $pc;
    }

    /** @return array<string, mixed> */
    private function ip(Dispositivo $d): array
    {
        return $this->getJson("/api/topologia/dispositivos/{$d->id}/ip")->assertOk()->json('data');
    }

    private function estatica(Dispositivo $d, string $ip, ?string $puerta = '192.168.1.1'): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$d->id}/ip", ['modo' => 'estatica', 'ip' => $ip, 'prefijo' => 24, 'puerta_enlace' => $puerta]);
    }

    public function test_la_pc_cableada_al_switch_del_router_recibe_ip_por_dhcp(): void
    {
        $pc = $this->pcEn($this->sw1, 'P2');

        $ip = $this->ip($pc);
        $this->assertSame(
            ['192.168.1.100', '255.255.255.0', '192.168.1.1', 'dhcp', 'R1', true],
            [$ip['ip'], $ip['mascara'], $ip['puerta_enlace'], $ip['origen'], $ip['servidor']['nombre'], $ip['internet']],
        );
        $this->assertSame([], $ip['alertas']);
        $this->assertSame('192.168.1.100', $this->ip($this->r1)['router']['concesiones'][0]['ip']);
        // La misma IP se ve en la topología del piso y se conserva al volver a consultar.
        $nodo = collect($this->getJson("/api/topologia/pisos/{$this->oficinaA->piso_id}/fisico")->json('data.nodos'))->firstWhere('id', $pc->id);
        $this->assertSame('192.168.1.100', $nodo['ip']);
        $this->assertSame('192.168.1.100', $this->ip($pc)['ip']);
    }

    public function test_sin_servidor_dhcp_la_pc_toma_apipa_y_el_ap_su_ip_de_fabrica(): void
    {
        $aislado = $this->registrarEn($this->oficinaB, $this->switch, ['nombre' => 'SW-AISLADO']);
        $pc = $this->pcEn($aislado, 'P1', $this->oficinaB);
        $ap = $this->registrarEn($this->oficinaB, $this->modeloDe('Access point', 'Ubiquiti', 'U6', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]));
        $this->cablear($ap, 'eth0', $aislado, 'P2');
        $this->putJson("/api/topologia/dispositivos/{$ap->id}/ip", ['modo' => 'dhcp', 'ip_fabrica' => '192.168.1.20'])->assertOk();

        $this->assertSame('apipa', $this->ip($pc)['origen']);
        $this->assertStringStartsWith('169.254.', $this->ip($pc)['ip']);
        $this->assertSame(['192.168.1.20', 'fabrica'], [$this->ip($ap)['ip'], $this->ip($ap)['origen']]);
        $this->assertFalse($this->ip($pc)['internet']);

        $suelta = $this->registrarEn($this->oficinaB, $this->pc);
        $this->assertSame(['sin_conexion', null], [$this->ip($suelta)['origen'], $this->ip($suelta)['ip']]);
    }

    public function test_al_quitar_el_cable_se_libera_la_ip(): void
    {
        $pc = $this->registrarEn($this->oficinaA, $this->pc);
        $cable = $this->cablear($pc, 'eth0', $this->sw1, 'P2');
        $this->assertSame('dhcp', $this->ip($pc)['origen']);

        $this->postJson("/api/conexiones/{$cable}/desconectar", ['motivo' => 'Retiro'])->assertOk();

        $this->assertSame('sin_conexion', $this->ip($pc)['origen']);
        $this->assertDatabaseCount('concesiones_dhcp', 0);
    }

    public function test_dos_routers_con_dhcp_en_el_mismo_switch_dan_alerta_y_responde_el_mas_cercano(): void
    {
        $r2 = $this->registrarEn($this->oficinaB, $this->router, ['nombre' => 'R2']);
        $this->configurar($r2, '192.168.2.1', '192.168.2.100', '192.168.2.110');
        $this->cablear($r2, 'LAN1', $this->sw1, 'P2');
        $lejos = $this->pcEn($this->sw1, 'P3');
        $cerca = $this->pcEn($r2, 'LAN2', $this->oficinaB);

        $this->assertSame('R1', $this->ip($lejos)['servidor']['nombre']);
        $this->assertSame(['R2', '192.168.2.100'], [$this->ip($cerca)['servidor']['nombre'], $this->ip($cerca)['ip']]);
        $this->assertStringContainsString('Dos servidores DHCP en la misma red: R1 y R2', $this->ip($lejos)['alertas'][0]);
        $this->assertNotEmpty($this->ip($this->r1)['alertas']);
    }

    public function test_dos_routers_en_redes_separadas_cada_oficina_toma_ip_de_su_router(): void
    {
        $r2 = $this->registrarEn($this->oficinaB, $this->router, ['nombre' => 'R2']);
        // La misma red en las dos oficinas es válida: no se ven entre sí.
        $this->configurar($r2, '192.168.1.1', '192.168.1.100', '192.168.1.110');
        $sw2 = $this->registrarEn($this->oficinaB, $this->switch, ['nombre' => 'SW2']);
        $this->cablear($r2, 'LAN1', $sw2, 'P1');
        $a = $this->pcEn($this->sw1, 'P2');
        $b = $this->pcEn($sw2, 'P2', $this->oficinaB);

        $this->assertSame(['R1', '192.168.1.100', []], [$this->ip($a)['servidor']['nombre'], $this->ip($a)['ip'], $this->ip($a)['alertas']]);
        $this->assertSame(['R2', '192.168.1.100', []], [$this->ip($b)['servidor']['nombre'], $this->ip($b)['ip'], $this->ip($b)['alertas']]);
    }

    public function test_router_en_cascada_toma_su_wan_del_primero_y_da_otra_red_a_los_suyos(): void
    {
        $r2 = $this->registrarEn($this->oficinaB, $this->router, ['nombre' => 'R2']);
        $this->configurar($r2, '192.168.2.1', '192.168.2.100', '192.168.2.110');
        $this->cablear($r2, 'WAN', $this->sw1, 'P2');
        $pc = $this->pcEn($r2, 'LAN1', $this->oficinaB);

        $wan = $this->ip($r2);
        $this->assertSame(['192.168.1.100', 'dhcp', 'R1', true], [$wan['ip'], $wan['origen'], $wan['servidor']['nombre'], $wan['internet']]);
        $this->assertSame(['192.168.2.100', 'R2', true, []], [$this->ip($pc)['ip'], $this->ip($pc)['servidor']['nombre'], $this->ip($pc)['internet'], $this->ip($pc)['alertas']]);

        // WAN y LAN en la misma red: falla en la realidad.
        $this->configurar($r2, '192.168.1.1', '192.168.1.150', '192.168.1.160')->assertOk();
        $this->assertStringContainsString('WAN y LAN de R2 se solapan', implode(' ', $this->ip($r2)['alertas']));
    }

    public function test_router_lan_a_lan_sin_dhcp_solo_deja_pasar(): void
    {
        $r2 = $this->registrarEn($this->oficinaB, $this->router, ['nombre' => 'R2']);
        $this->configurar($r2, '192.168.1.2', null, null);
        $this->cablear($r2, 'LAN1', $this->sw1, 'P2');
        $pc = $this->pcEn($r2, 'LAN2', $this->oficinaB);

        $this->assertSame(['R1', '192.168.1.100', []], [$this->ip($pc)['servidor']['nombre'], $this->ip($pc)['ip'], $this->ip($pc)['alertas']]);
    }

    public function test_una_ip_manual_que_no_alcanza_a_su_router_no_tiene_internet(): void
    {
        $pc = $this->pcEn($this->sw1, 'P2');
        $fijar = function (string $ip, int $prefijo, ?string $puerta) use ($pc): bool {
            $this->putJson("/api/topologia/dispositivos/{$pc->id}/ip", ['modo' => 'estatica', 'ip' => $ip, 'prefijo' => $prefijo, 'puerta_enlace' => $puerta])->assertOk();

            return $this->ip($pc)['internet'];
        };

        $this->assertTrue($fijar('192.168.1.200', 24, '192.168.1.1'));
        $this->assertFalse($fijar('172.16.0.77', 24, '192.168.1.1'), 'IP de otra red');
        $this->assertFalse($fijar('192.168.1.200', 25, '192.168.1.1'), 'Con esa máscara no alcanza a su puerta de enlace');
        $this->assertFalse($fijar('192.168.1.200', 24, null), 'Sin puerta de enlace');
    }

    public function test_ip_estaticas_el_dhcp_las_salta_y_avisa_duplicadas_o_fuera_de_red(): void
    {
        $fija = $this->pcEn($this->sw1, 'P2');
        $this->estatica($fija, '192.168.1.100')->assertOk();
        $dinamica = $this->pcEn($this->sw1, 'P3');
        $this->assertSame('192.168.1.101', $this->ip($dinamica)['ip']);
        $this->assertSame(['estatica', true], [$this->ip($fija)['origen'], $this->ip($fija)['internet']]);

        $repetida = $this->pcEn($this->sw1, 'P4');
        $this->estatica($repetida, '192.168.1.100')->assertJsonValidationErrors(['ip']);

        // Se fijó estando sin cable: al conectarlo se avisa en los dos.
        $suelta = $this->registrarEn($this->oficinaA, $this->pc);
        $this->estatica($suelta, '192.168.1.100')->assertOk();
        $this->cablear($suelta, 'eth0', $this->sw1, 'P5');
        $this->assertStringContainsString('duplicada', $this->ip($fija)['alertas'][0]);

        $this->estatica($repetida, '10.0.0.5', '10.0.0.1')->assertOk();
        $this->assertStringContainsString('fuera de la red de R1', $this->ip($repetida)['alertas'][0]);
        $this->estatica($repetida, '192.168.1.255')->assertJsonValidationErrors(['ip']);
    }

    public function test_el_dhcp_entrega_las_ip_por_orden_de_equipo(): void
    {
        $a = $this->pcEn($this->sw1, 'P2');
        $b = $this->pcEn($this->sw1, 'P3');
        // Un cambio en el equipo mueve su fila en la base: no altera el orden de entrega.
        DB::table('dispositivos')->where('id', $a->id)->update(['updated_at' => now()]);

        $this->assertSame(['192.168.1.100', '192.168.1.101'], [$this->ip($a)['ip'], $this->ip($b)['ip']]);
    }

    public function test_rechaza_una_ip_que_ya_usa_otro_equipo_de_la_red(): void
    {
        $a = $this->pcEn($this->sw1, 'P2');
        $b = $this->pcEn($this->sw1, 'P3');
        $this->assertSame('192.168.1.101', $this->ip($b)['ip']);

        // La tiene otro por DHCP: no se le quita.
        $this->estatica($a, '192.168.1.101')->assertJsonValidationErrors(['ip' => "ya la usa {$b->fresh()->nombre}"]);
        $this->assertSame('192.168.1.101', $this->ip($b)['ip']);
        // La del router.
        $this->estatica($a, '192.168.1.1')->assertJsonValidationErrors(['ip' => 'ya la usa R1']);
        // La propia se puede fijar, y el router no puede tomar una fijada.
        $this->estatica($a, '192.168.1.100')->assertOk();
        $this->configurar($this->r1, '192.168.1.100', '192.168.1.105', '192.168.1.110')->assertJsonValidationErrors(['ip_lan']);

        // En otra red la misma IP es válida.
        $aislado = $this->registrarEn($this->oficinaB, $this->switch, ['nombre' => 'SW-AISLADO']);
        $this->estatica($this->pcEn($aislado, 'P1', $this->oficinaB), '192.168.1.100')->assertOk();
    }

    public function test_avisa_si_la_mascara_manual_no_es_la_de_la_red(): void
    {
        $pc = $this->pcEn($this->sw1, 'P2');
        $fijar = fn (int $prefijo) => $this->putJson("/api/topologia/dispositivos/{$pc->id}/ip", ['modo' => 'estatica', 'ip' => '192.168.1.50', 'prefijo' => $prefijo, 'puerta_enlace' => '192.168.1.1'])->assertOk()->json('data.alertas');

        $this->assertSame(['La máscara no coincide con la de la red: 255.255.0.0. R1 usa 255.255.255.0.'], $fijar(16));
        $this->assertSame([], $fijar(24));
    }

    public function test_rango_lleno_deja_al_ultimo_sin_ip_del_dhcp(): void
    {
        $this->configurar($this->r1, '192.168.1.1', '192.168.1.100', '192.168.1.100', ['salida_internet' => true])->assertOk();
        $primera = $this->pcEn($this->sw1, 'P2');
        $segunda = $this->pcEn($this->sw1, 'P3');

        $this->assertSame('192.168.1.100', $this->ip($primera)['ip']);
        $this->assertSame('apipa', $this->ip($segunda)['origen']);
        $this->assertStringContainsString('Rango DHCP de R1 lleno', $this->ip($segunda)['alertas'][0]);
    }

    public function test_la_laptop_conectada_al_wifi_recibe_ip_del_router_del_ap(): void
    {
        $ap = $this->registrarEn($this->oficinaA, $this->modeloDe('Access point', 'Ubiquiti', 'U6', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]), ['nombre' => 'AP1']);
        $this->cablear($ap, 'eth0', $this->sw1, 'P2');
        $laptop = $this->registrarEn($this->oficinaB, $this->modeloDe('Laptop', 'Dell', 'Latitude', [['eth0', 'cobre'], ['wlan0', 'inalambrico']]));
        $this->postJson("/api/topologia/dispositivos/{$ap->id}/wifi/redes", ['ssid' => 'UTIC', 'seguridad' => 'abierta', 'banda' => '5'])->assertCreated();
        $this->assertSame('sin_conexion', $this->ip($laptop)['origen']);

        $this->putJson("/api/topologia/dispositivos/{$laptop->id}/wifi/conexion", ['red_id' => RedInalambrica::value('id')])->assertOk();

        $ip = $this->ip($laptop);
        $this->assertSame(['dhcp', 'R1'], [$ip['origen'], $ip['servidor']['nombre']]);
        // El AP también pidió IP: hay dos concesiones.
        $this->assertCount(2, $this->ip($this->r1)['router']['concesiones']);
    }

    public function test_los_puertos_del_router_se_distinguen_wan_y_lan_y_avisa_si_la_pc_va_al_wan(): void
    {
        $funciones = collect($this->getJson("/api/dispositivos/{$this->r1->id}/puertos-disponibles")->assertOk()->json('data.puertos'))
            ->pluck('funcion', 'nombre')->all();
        $this->assertSame(['WAN' => 'wan', 'LAN1' => 'lan', 'LAN2' => 'lan', 'LAN3' => 'lan'], $funciones);
        $this->assertNull($this->getJson("/api/dispositivos/{$this->sw1->id}/puertos-disponibles")->json('data.puertos.0.funcion'));

        // Al elegir otro puerto como WAN, cambia la marca.
        $this->configurar($this->r1, '192.168.1.1', '192.168.1.100', '192.168.1.110', ['interfaz_wan_id' => $this->r1->interfaces()->where('nombre', 'LAN3')->value('id')]);
        $funciones = collect($this->getJson("/api/dispositivos/{$this->r1->id}/puertos-disponibles")->json('data.puertos'))->pluck('funcion', 'nombre');
        $this->assertSame(['wan', 'lan'], [$funciones['LAN3'], $funciones['WAN']]);

        $pc = $this->pcEn($this->r1, 'LAN3');
        $ip = $this->ip($pc);
        $this->assertSame('apipa', $ip['origen']);
        $this->assertContains('Conectado al puerto WAN de R1: los equipos van en un puerto LAN.', $ip['alertas']);
    }

    public function test_router_sin_configurar_sugiere_una_red_libre_para_activar_dhcp(): void
    {
        $r2 = $this->registrarEn($this->oficinaB, $this->router, ['nombre' => 'R2']);
        $sugerida = $this->ip($r2)['router']['sugerencia'];
        // R1 ya usa 192.168.1.0/24: se sugiere la siguiente red libre.
        $this->assertSame(['192.168.2.1', '192.168.2.100', '192.168.2.200'], [$sugerida['ip_lan'], $sugerida['dhcp_inicio'], $sugerida['dhcp_fin']]);
        $this->putJson("/api/topologia/dispositivos/{$r2->id}/router", $sugerida)->assertOk();
        $this->assertNull($this->ip($r2)['router']['sugerencia']);
    }

    public function test_valida_la_red_del_router_y_solo_quien_direcciona_configura(): void
    {
        $this->configurar($this->r1, '192.168.1.0', '192.168.1.100', '192.168.1.110')->assertJsonValidationErrors(['ip_lan']);
        $this->configurar($this->r1, '192.168.1.1', '192.168.2.100', '192.168.2.110')->assertJsonValidationErrors(['dhcp_inicio']);
        $this->configurar($this->r1, '192.168.1.1', '192.168.1.110', '192.168.1.100')->assertJsonValidationErrors(['dhcp_fin']);
        $this->putJson("/api/topologia/dispositivos/{$this->sw1->id}/router", ['ip_lan' => '10.0.0.1', 'prefijo_lan' => 24, 'dhcp_activo' => false, 'salida_internet' => false])
            ->assertUnprocessable();

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->assertFalse($this->ip($this->r1)['puede_configurar']);
        $this->configurar($this->r1, '192.168.1.1', '192.168.1.100', '192.168.1.110')->assertForbidden();
    }
}
