<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class TablaInstitucionalTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    public function test_lista_vlan_y_subredes_con_uso_puerta_de_enlace_y_ambientes(): void
    {
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $oficina = $this->ambiente('Oficina', 1);
        $laboratorio = $this->ambiente('Laboratorio', 2);
        $router = $this->registrarEn($oficina, $this->modeloDe('Router', 'Cisco', 'ISR', [['Gi0/0', 'cobre']]), ['nombre' => 'RT-01']);
        $switch = $this->registrarEn($laboratorio, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre']]), ['nombre' => 'SW-01']);
        $pc = $this->registrarEn($laboratorio, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-01']);

        $dominio = DominioDireccionamiento::where('por_defecto', true)->sole();
        $vlan10 = $dominio->vlans()->create(['numero' => 10, 'nombre' => 'Administrativos']);
        $dominio->vlans()->create(['numero' => 99, 'nombre' => 'Reserva']);
        $subred = $dominio->subredes()->create(['red' => '192.168.10.0/28', 'vlan_id' => $vlan10->id, 'puerta_enlace' => '192.168.10.1']);
        $subred->rangos()->create(['ip_inicio' => '192.168.10.10', 'ip_fin' => '192.168.10.14']);

        $this->postJson("/api/direccionamiento/dispositivos/{$router->id}/interfaces/{$router->interfaces()->value('id')}/ips", [
            'subred_id' => $subred->id, 'modo' => 'estatica', 'direccion' => '192.168.10.1',
        ])->assertCreated();
        // La PC sin IP cuenta por estar cableada a un puerto de acceso de la VLAN 10.
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'), 'tramo' => 'parcheo',
            'a' => ['interfaz_id' => $pc->interfaces()->value('id'), 'cara' => null], 'b' => ['interfaz_id' => $switch->interfaces()->value('id'), 'cara' => null],
        ])->assertCreated();
        $this->putJson("/api/direccionamiento/dispositivos/{$switch->id}/interfaces/{$switch->interfaces()->value('id')}/vlan", [
            'modo_puerto' => 'acceso', 'vlan_acceso_id' => $vlan10->id,
        ])->assertOk();

        $filas = $this->getJson('/api/direccionamiento/tabla')->assertOk()->json('data');
        $this->assertSame([10, 99], array_map(fn ($f) => $f['vlan']['numero'], $filas));
        [$diez, $reserva] = $filas;
        $this->assertSame('192.168.10.0/28', $diez['subred']['red']);
        $this->assertSame('RT-01', $diez['puerta_dispositivo']['nombre']);
        // 14 asignables: 1 usada (la puerta de enlace), 5 en DHCP; libres 14 - 5 - 1 - 1 = 7.
        $this->assertSame(['total' => 14, 'usadas' => 1, 'dinamicas' => 0, 'en_dhcp' => 5, 'libres' => 7], $diez['uso']);
        $this->assertSame(['Oficina', 'Laboratorio'], array_column($diez['ambientes'], 'nombre'));
        $this->assertNull($reserva['subred']);

        $this->actingAs($this->conRol('Consulta'));
        $this->getJson('/api/direccionamiento/tabla?dominio_id='.$dominio->id)->assertOk()->assertJsonCount(2, 'data');
    }
}
