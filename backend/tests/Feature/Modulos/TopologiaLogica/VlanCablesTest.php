<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** VLAN por color: el cable toma la VLAN de los puertos en que termina, también a través del patch panel. */
class VlanCablesTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private Dispositivo $sw1;

    private Dispositivo $sw2;

    private Dispositivo $pc;

    private Dispositivo $patch;

    /** @var array<int, Vlan> */
    private array $vlan = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->sala = $this->ambiente('Sala', 1);
        $modelo = $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Gi0/3', 'cobre']]);
        $this->sw1 = $this->registrarEn($this->sala, $modelo, ['nombre' => 'SW-01']);
        $this->sw2 = $this->registrarEn($this->sala, $modelo, ['nombre' => 'SW-02']);
        $this->pc = $this->registrarEn($this->sala, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-01']);
        $this->patch = $this->registrarEn($this->sala, $this->modeloDe('Patch panel', 'Panduit', 'PP24', [['1', 'cobre'], ['2', 'cobre']]), ['nombre' => 'PP-01']);
        $dominio = DominioDireccionamiento::where('por_defecto', true)->sole();
        foreach ([1, 10, 20, 30] as $n) {
            $this->vlan[$n] = $dominio->vlans()->create(['numero' => $n, 'nombre' => "VLAN {$n}"]);
        }
    }

    private function conectar(Dispositivo $a, string $pa, Dispositivo $b, string $pb, ?string $caraB = null): int
    {
        $id = fn (Dispositivo $d, string $p) => $d->interfaces()->where('nombre', $p)->value('id');

        return $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $id($a, $pa)],
            'b' => ['interfaz_id' => $id($b, $pb), 'cara' => $caraB],
        ])->assertCreated()->json('data.id');
    }

    private function configurar(Dispositivo $d, string $puerto, array $datos): void
    {
        $id = $d->interfaces()->where('nombre', $puerto)->value('id');
        $this->putJson("/api/direccionamiento/dispositivos/{$d->id}/interfaces/{$id}/vlan", $datos)->assertOk();
    }

    private function acceso(Dispositivo $d, string $puerto, int $vlan): void
    {
        $this->configurar($d, $puerto, ['modo_puerto' => 'acceso', 'vlan_acceso_id' => $this->vlan[$vlan]->id]);
    }

    private function troncal(Dispositivo $d, string $puerto, int ...$vlans): void
    {
        $this->configurar($d, $puerto, [
            'modo_puerto' => 'troncal', 'vlan_nativa_id' => $this->vlan[1]->id, 'vlans' => array_map(fn ($n) => $this->vlan[$n]->id, $vlans),
        ]);
    }

    private function cable(int $id): array
    {
        return collect($this->getJson("/api/topologia/pisos/{$this->sala->piso_id}/fisico")->assertOk()->json('data.cables'))->firstWhere('id', $id);
    }

    /** @return array{0: string, 1: list<int>, 2: bool} */
    private function resumen(int $id): array
    {
        $vlan = $this->cable($id)['vlan'];

        return [$vlan['modo'], array_column($vlan['vlans'], 'numero'), $vlan['conflicto']];
    }

    public function test_cada_vlan_tiene_su_color_y_se_puede_cambiar(): void
    {
        $this->assertSame(array_slice(Vlan::PALETA, 0, 4), array_map(fn (Vlan $v) => $v->color, array_values($this->vlan)));

        $url = '/api/direccionamiento/vlans/'.$this->vlan[10]->id;
        $this->putJson($url, ['numero' => 10, 'nombre' => 'UTIC', 'color' => 'verde'])->assertJsonValidationErrors(['color' => 'Elija un color válido.']);
        $this->putJson($url, ['numero' => 10, 'nombre' => 'UTIC', 'color' => '#123456'])->assertOk()->assertJsonPath('data.color', '#123456');
        $this->putJson($url, ['numero' => 10, 'nombre' => 'UTIC'])->assertOk()->assertJsonPath('data.color', '#123456');
    }

    public function test_el_cable_lleva_la_vlan_de_acceso_en_todo_el_camino_por_el_patch_panel(): void
    {
        $frente = $this->conectar($this->sw1, 'Gi0/1', $this->patch, '1', 'frontal');
        $detras = $this->conectar($this->pc, 'eth0', $this->patch, '1', 'posterior');
        $otro = $this->conectar($this->sw1, 'Gi0/2', $this->patch, '2', 'frontal');
        $this->assertNull($this->cable($detras)['vlan']);

        $this->acceso($this->sw1, 'Gi0/1', 10);
        $this->assertSame(['acceso', [10], false], $this->resumen($frente));
        $this->assertSame(['acceso', [10], false], $this->resumen($detras));
        $this->assertSame($this->vlan[10]->color, $this->cable($detras)['vlan']['vlans'][0]['color']);
        $this->assertNull($this->cable($otro)['vlan']);

        // También en los puertos de cada equipo (vista del rack), aunque el patch panel no tenga VLAN propia.
        $panel = collect($this->getJson("/api/dispositivos/{$this->patch->id}/puertos-disponibles")->assertOk()->json('data.puertos'))->firstWhere('nombre', '1');
        $this->assertFalse($panel['admite_vlan']);
        $this->assertSame([10, 10], array_map(fn ($c) => $c['vlan']['vlans'][0]['numero'], $panel['conexiones']));
        $puerto = $this->getJson("/api/dispositivos/{$this->sw1->id}/puertos-disponibles")->assertJsonPath('data.puede_vlan', true)->json('data.puertos.0');
        $this->assertSame([true, 'acceso', 10], [$puerto['admite_vlan'], $puerto['vlan']['modo'], $puerto['vlan']['acceso']['numero']]);
    }

    public function test_entre_troncales_pasan_las_vlan_comunes_y_avisa_si_los_extremos_no_coinciden(): void
    {
        $id = $this->conectar($this->sw1, 'Gi0/3', $this->sw2, 'Gi0/3');

        $this->troncal($this->sw1, 'Gi0/3', 10, 20);
        $this->assertSame(['troncal', [10, 20], false], $this->resumen($id));
        $this->getJson('/api/direccionamiento/vlans')->assertJsonPath('data.0.nativa_count', 1)->assertJsonPath('data.1.nativa_count', 0);
        $this->troncal($this->sw2, 'Gi0/3', 20, 30);
        $this->assertSame(['troncal', [20], false], $this->resumen($id));
        $this->troncal($this->sw2, 'Gi0/3', 30);
        $this->assertSame(['troncal', [10, 20, 30], true], $this->resumen($id));
        $this->acceso($this->sw2, 'Gi0/3', 10);
        $this->assertSame(['troncal', [10, 20], true], $this->resumen($id));
        $this->acceso($this->sw1, 'Gi0/3', 20);
        $this->assertSame(['acceso', [10, 20], true], $this->resumen($id));
        $this->acceso($this->sw1, 'Gi0/3', 10);
        $this->assertSame(['acceso', [10], false], $this->resumen($id));
    }

    public function test_el_puerto_agregado_toma_la_vlan_de_su_agregacion(): void
    {
        $id = $this->conectar($this->sw1, 'Gi0/1', $this->sw2, 'Gi0/1');
        $miembros = $this->sw1->interfaces()->whereIn('nombre', ['Gi0/1', 'Gi0/2'])->pluck('id')->all();
        $this->postJson("/api/direccionamiento/dispositivos/{$this->sw1->id}/interfaces", ['tipo_logico' => 'agregacion', 'miembros' => $miembros])->assertCreated();
        $this->troncal($this->sw1, 'Port-channel1', 10);

        $this->assertSame(['troncal', [10], false], $this->resumen($id));
        $puerto = $this->getJson("/api/dispositivos/{$this->sw1->id}/puertos-disponibles")->json('data.puertos.0');
        $this->assertSame([false, 'troncal'], [$puerto['admite_vlan'], $puerto['vlan']['modo']]);
    }

    public function test_el_color_del_cable_se_cambia_y_vuelve_al_de_su_tipo(): void
    {
        $a = $this->conectar($this->sw1, 'Gi0/1', $this->patch, '1', 'frontal');
        $b = $this->conectar($this->pc, 'eth0', $this->patch, '1', 'posterior');
        $this->assertNull($this->cable($a)['color']);

        $this->putJson('/api/conexiones/color', ['conexiones' => [$a, $b], 'color' => 'rojo'])->assertJsonValidationErrors(['color' => 'Elija un color válido.']);
        $this->putJson('/api/conexiones/color', ['conexiones' => [$a, $b], 'color' => '#DC2626'])->assertNoContent();
        $this->assertSame(['#dc2626', '#dc2626'], [$this->cable($a)['color'], $this->cable($b)['color']]);
        $this->putJson('/api/conexiones/color', ['conexiones' => [$a], 'color' => null])->assertNoContent();
        $this->assertSame([null, '#dc2626'], [$this->cable($a)['color'], $this->cable($b)['color']]);

        // Desconectado es parte del historial: no cambia ninguno. Sin permiso de cableado tampoco.
        $this->postJson("/api/conexiones/{$b}/desconectar")->assertOk();
        $this->putJson('/api/conexiones/color', ['conexiones' => [$a, $b], 'color' => '#16a34a'])->assertJsonValidationErrors(['conexion']);
        $this->assertNull($this->cable($a)['color']);
        $this->actingAs($this->conRol('Consulta'));
        $this->putJson('/api/conexiones/color', ['conexiones' => [$a], 'color' => '#16a34a'])->assertForbidden();
    }
}
