<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Redes IP: plan, IP usadas y libres, reservas y diferencias con los routers. */
class PlanRedesTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $oficina;

    private ModeloDispositivo $pc;

    private Dispositivo $r1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->oficina = $this->ambiente('Oficina 1', 1);
        $this->pc = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]);
        $router = $this->modeloDe('Router', 'TP-Link', 'Archer', [['WAN', 'cobre'], ['LAN1', 'cobre'], ['LAN2', 'cobre'], ['LAN3', 'cobre']]);
        $this->r1 = $this->registrarEn($this->oficina, $router, ['nombre' => 'R1']);
        $this->router('172.16.0.1');
    }

    private function router(string $ip, int $prefijo = 24): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$this->r1->id}/router", [
            'ip_lan' => $ip, 'prefijo_lan' => $prefijo, 'dhcp_activo' => true, 'dhcp_inicio' => '172.16.0.10', 'dhcp_fin' => '172.16.0.20', 'salida_internet' => false,
        ]);
    }

    private function pcEn(string $puerto, string $nombre): Dispositivo
    {
        $pc = $this->registrarEn($this->oficina, $this->pc, ['nombre' => $nombre]);
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $pc->interfaces()->value('id')],
            'b' => ['interfaz_id' => $this->r1->interfaces()->where('nombre', $puerto)->value('id')],
        ])->assertCreated();

        return $pc;
    }

    private function red(string $red = '172.16.0.0/24', ?string $puerta = '172.16.0.1'): int
    {
        return $this->postJson('/api/direccionamiento/subredes', [
            'dominio_direccionamiento_id' => DominioDireccionamiento::where('por_defecto', true)->value('id'), 'red' => $red, 'puerta_enlace' => $puerta,
        ])->assertCreated()->json('data.id');
    }

    private function reservar(int $red, string $ip, string $motivo = 'Futura cámara'): TestResponse
    {
        return $this->postJson("/api/direccionamiento/subredes/{$red}/reservas", ['direccion' => $ip, 'motivo' => $motivo]);
    }

    private function anotar(Dispositivo $d, string $ip, array $extra = []): TestResponse
    {
        return $this->putJson("/api/topologia/dispositivos/{$d->id}/ip", ['modo' => 'estatica', 'ip' => $ip, 'prefijo' => 24, 'puerta_enlace' => '172.16.0.1'] + $extra);
    }

    private function ip(Dispositivo $d): ?string
    {
        return $this->getJson("/api/topologia/dispositivos/{$d->id}/ip")->json('data.ip');
    }

    public function test_muestra_quien_usa_cada_ip_y_los_tramos_libres(): void
    {
        $this->pcEn('LAN1', 'PC1');
        $this->anotar($this->pcEn('LAN2', 'PC2'), '172.16.0.50')->assertOk();
        $red = $this->red();

        $this->getJson('/api/direccionamiento/plan')->assertOk()
            ->assertJsonPath('data.redes.0.uso', ['total' => 254, 'anotadas' => 1, 'simuladas' => 1, 'reservadas' => 0, 'libres' => 251])
            ->assertJsonPath('data.redes.0.routers.0.nombre', 'R1')
            ->assertJsonPath('data.redes.0.avisos', [])
            ->assertJsonPath('data.redes.0.propuesta', [
                'ip_lan' => '172.16.0.1', 'prefijo_lan' => 24, 'dhcp_activo' => true, 'dhcp_inicio' => '172.16.0.100', 'dhcp_fin' => '172.16.0.200', 'dns' => null,
            ])
            ->assertJsonPath('data.sin_plan', []);
        $detalle = $this->getJson("/api/direccionamiento/plan/{$red}")->assertOk()->json('data');
        $this->assertSame(
            [['172.16.0.1', 'router', 'R1'], ['172.16.0.10', 'dhcp', 'PC1'], ['172.16.0.50', 'estatica', 'PC2']],
            array_map(fn ($d) => [$d['ip'], $d['origen'], $d['equipo']['nombre']], $detalle['direcciones']),
        );
        $this->assertSame([
            ['172.16.0.2', '172.16.0.9', 8, false], ['172.16.0.11', '172.16.0.20', 10, true],
            ['172.16.0.21', '172.16.0.49', 29, false], ['172.16.0.51', '172.16.0.254', 204, false],
        ], array_map(array_values(...), $detalle['tramos_libres']));
    }

    public function test_avisa_las_redes_sin_registrar_y_las_que_no_coinciden_con_el_router(): void
    {
        $this->getJson('/api/direccionamiento/plan')
            ->assertJsonPath('data.redes', [])
            ->assertJsonPath('data.sin_plan.0.red', '172.16.0.0/24')
            ->assertJsonPath('data.sin_plan.0.router.nombre', 'R1');

        $red = $this->red('172.16.0.0/22', '172.16.0.1');
        $this->getJson('/api/direccionamiento/plan')
            ->assertJsonPath('data.sin_plan', [])
            ->assertJsonPath('data.redes.0.avisos', ['R1 usa la red 172.16.0.0/24 y el plan dice 172.16.0.0/22.']);

        $this->putJson("/api/direccionamiento/subredes/{$red}", ['red' => '172.16.0.0/24', 'puerta_enlace' => '172.16.0.254'])->assertOk();
        $this->getJson("/api/direccionamiento/plan/{$red}")
            ->assertJsonPath('data.avisos', ['La puerta de enlace de R1 es 172.16.0.1 y el plan dice 172.16.0.254.']);
    }

    public function test_el_dhcp_no_entrega_una_ip_reservada(): void
    {
        $pc = $this->pcEn('LAN1', 'PC1');
        $this->assertSame('172.16.0.10', $this->ip($pc));

        $red = $this->red();
        $reserva = $this->reservar($red, '172.16.0.10')->assertCreated()
            ->assertJsonPath('data.uso.reservadas', 1)
            ->assertJsonPath('data.direcciones.1.motivo', 'Futura cámara')
            ->json('data.direcciones.1.reserva_id');
        $this->assertSame('172.16.0.11', $this->ip($pc));

        $this->deleteJson("/api/direccionamiento/subredes/{$red}")->assertJsonValidationErrors(['subred']);
        $this->deleteJson("/api/direccionamiento/reservas/{$reserva}")->assertNoContent();
        $this->assertSame('172.16.0.10', $this->ip($this->pcEn('LAN2', 'PC2')));
        $this->deleteJson("/api/direccionamiento/subredes/{$red}")->assertNoContent();
    }

    public function test_no_reserva_una_ip_ajena_a_la_red_ni_una_ocupada(): void
    {
        $this->anotar($this->pcEn('LAN1', 'PC1'), '172.16.0.50')->assertOk();
        $red = $this->red();

        $this->reservar($red, '10.0.0.5')->assertJsonValidationErrors(['direccion' => 'Escriba una IP de la red 172.16.0.0/24.']);
        $this->reservar($red, '172.16.0.255')->assertJsonValidationErrors(['direccion']);
        $this->reservar($red, '172.16.0.1')->assertJsonValidationErrors(['direccion']);
        $this->reservar($red, '172.16.0.50')->assertJsonValidationErrors(['direccion' => 'La IP 172.16.0.50 ya la usa PC1.']);
        $this->reservar($red, '172.16.0.60', '')->assertJsonValidationErrors(['motivo' => 'Escriba para qué se reserva.']);
        $this->reservar($red, '172.16.0.60')->assertCreated();
        $this->reservar($red, '172.16.0.60')->assertJsonValidationErrors(['direccion' => 'La IP 172.16.0.60 ya está reservada: Futura cámara.']);
    }

    public function test_la_ip_reservada_se_anota_solo_al_usar_la_reserva(): void
    {
        $pc = $this->pcEn('LAN1', 'PC1');
        $this->reservar($this->red(), '172.16.0.60')->assertCreated();

        $this->anotar($pc, '172.16.0.60')->assertJsonValidationErrors(['ip' => 'La IP 172.16.0.60 está reservada: Futura cámara.', 'reserva']);
        $this->router('172.16.0.60')->assertJsonValidationErrors(['ip_lan']);
        $this->anotar($pc, '172.16.0.60', ['usar_reserva' => true])->assertOk()->assertJsonPath('data.ip', '172.16.0.60');
        $this->assertSame(0, AsignacionIp::reservas()->count());
    }

    public function test_propone_ip_libres_fuera_del_rango_del_dhcp(): void
    {
        $pc = $this->pcEn('LAN1', 'PC1');
        $this->reservar($this->red(), '172.16.0.3')->assertCreated();

        $this->getJson("/api/topologia/dispositivos/{$pc->id}/ip/libres")->assertOk()
            ->assertJsonPath('data', ['red' => '172.16.0.0/24', 'prefijo' => 24, 'puerta_enlace' => '172.16.0.1', 'libres' => ['172.16.0.2', '172.16.0.4', '172.16.0.5', '172.16.0.6']]);
        // Sin conexión no se sabe de qué red es.
        $suelta = $this->registrarEn($this->oficina, $this->pc);
        $this->getJson("/api/topologia/dispositivos/{$suelta->id}/ip/libres")->assertOk()->assertJsonPath('data', null);
    }

    public function test_pone_la_red_en_un_router_y_conserva_lo_demas(): void
    {
        $pc = $this->pcEn('LAN1', 'PC1');
        $wan = $this->r1->interfaces()->where('nombre', 'LAN3')->value('id');
        $this->putJson("/api/topologia/dispositivos/{$this->r1->id}/router", [
            'ip_lan' => '172.16.0.1', 'prefijo_lan' => 24, 'dhcp_activo' => true, 'dhcp_inicio' => '172.16.0.10', 'dhcp_fin' => '172.16.0.20',
            'salida_internet' => true, 'dns' => '8.8.8.8', 'interfaz_wan_id' => $wan,
        ])->assertOk();
        $red = $this->red('192.168.20.0/24', '192.168.20.1');

        $this->getJson("/api/direccionamiento/plan/{$red}/routers")->assertOk()->assertJsonPath('data', [
            ['id' => $this->r1->id, 'nombre' => 'R1', 'actual' => '172.16.0.0/24', 'equipos' => 1, 'ya_la_usa' => false, 'configurado' => true],
        ]);
        $this->putJson("/api/direccionamiento/plan/{$red}/router", ['dispositivo_id' => $this->r1->id])->assertOk()
            ->assertJsonPath('data.routers.0.nombre', 'R1')
            ->assertJsonPath('data.avisos', []);
        $this->assertSame('192.168.20.100', $this->ip($pc));
        $this->getJson("/api/topologia/dispositivos/{$this->r1->id}/ip")
            ->assertJsonPath('data.router.salida_internet', true)
            ->assertJsonPath('data.router.dns', '8.8.8.8')
            ->assertJsonPath('data.router.interfaz_wan_id', $wan);
        $this->getJson("/api/direccionamiento/plan/{$red}/routers")->assertJsonPath('data.0.ya_la_usa', true);

        // Una PC no es un router.
        $this->putJson("/api/direccionamiento/plan/{$red}/router", ['dispositivo_id' => $pc->id])->assertStatus(422);
        $this->putJson("/api/direccionamiento/plan/{$red}/router", [])->assertJsonValidationErrors(['dispositivo_id' => 'Elija el router.']);
    }

    public function test_pone_la_red_de_una_vlan_sin_tocar_la_local(): void
    {
        $dominio = DominioDireccionamiento::where('por_defecto', true)->value('id');
        $vlan = $this->postJson('/api/direccionamiento/vlans', ['dominio_direccionamiento_id' => $dominio, 'numero' => 30, 'nombre' => 'LAB', 'color' => '#16a34a'])->assertCreated()->json('data.id');
        $red = $this->postJson('/api/direccionamiento/subredes', ['dominio_direccionamiento_id' => $dominio, 'red' => '192.168.30.0/24', 'puerta_enlace' => '192.168.30.1', 'vlan_id' => $vlan])
            ->assertCreated()->json('data.id');

        $this->getJson("/api/direccionamiento/plan/{$red}/routers")->assertJsonPath('data.0.actual', null);
        $this->putJson("/api/direccionamiento/plan/{$red}/router", ['dispositivo_id' => $this->r1->id])->assertOk()->assertJsonPath('data.avisos', []);
        $this->getJson("/api/topologia/dispositivos/{$this->r1->id}/ip")
            ->assertJsonPath('data.router.ip_lan', '172.16.0.1')
            ->assertJsonPath('data.router.redes_vlan.0.ip_lan', '192.168.30.1');
    }

    public function test_quien_consulta_ve_el_plan_pero_no_lo_cambia(): void
    {
        $red = $this->red();
        $this->reservar($red, '172.16.0.60')->assertCreated();
        // En otro edificio no ve el nombre de los equipos de este (RN-27).
        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->registrarAmbienteAjeno()));

        $this->getJson("/api/direccionamiento/plan/{$red}")->assertOk()->assertJsonPath('data.direcciones.0.equipo', ['id' => null, 'nombre' => 'Router de otra área']);
        $this->reservar($red, '172.16.0.61')->assertForbidden();
        $this->getJson("/api/direccionamiento/plan/{$red}/routers")->assertForbidden();
        $this->putJson("/api/direccionamiento/plan/{$red}/router", ['dispositivo_id' => $this->r1->id])->assertForbidden();
        $this->deleteJson('/api/direccionamiento/reservas/'.AsignacionIp::reservas()->value('id'))->assertForbidden();
    }

    private function registrarAmbienteAjeno(): int
    {
        return $this->ambiente('Oficina ajena', 2)->id;
    }

    public function test_el_reporte_y_el_diagrama_distinguen_la_ip_anotada(): void
    {
        $pc = $this->pcEn('LAN1', 'PC1');
        $this->anotar($pc, '172.16.0.50')->assertOk();
        $this->reservar($this->red(), '172.16.0.60')->assertCreated();

        $this->getJson('/api/reportes/redes')->assertOk()
            ->assertJsonPath('data.0.direcciones.*.origen', ['router', 'estatica', 'reservada'])
            ->assertJsonPath('data.0.direcciones.2.motivo', 'Futura cámara');
        $this->get('/api/reportes/redes/exportar?formato=csv')->assertOk();
        $nodo = collect($this->getJson("/api/topologia/pisos/{$this->oficina->piso_id}/fisico")->json('data.nodos'))->firstWhere('id', $pc->id);
        $this->assertSame(['172.16.0.50', 'estatica'], [$nodo['ip'], $nodo['ip_origen']]);
    }
}
