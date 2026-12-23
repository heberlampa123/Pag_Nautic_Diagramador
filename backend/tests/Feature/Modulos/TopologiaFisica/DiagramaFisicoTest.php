<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class DiagramaFisicoTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private Ambiente $laboratorio;

    private Dispositivo $switch;

    private Dispositivo $pc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala de servidores', 1);
        $this->laboratorio = $this->ambiente('Laboratorio', 2);
        $this->switch = $this->registrarEn($this->sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre']]), ['nombre' => 'SW-01']);
        $this->pc = $this->registrarEn($this->laboratorio, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-LAB']);
    }

    private function url(?Ambiente $ambiente = null): string
    {
        return '/api/topologia/pisos/'.($ambiente ?? $this->sala)->piso_id.'/fisico';
    }

    private function conectar(Dispositivo $a, string $pa, Dispositivo $b, string $pb): int
    {
        return $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $a->interfaces()->where('nombre', $pa)->value('id')],
            'b' => ['interfaz_id' => $b->interfaces()->where('nombre', $pb)->value('id')],
        ])->assertCreated()->json('data.id');
    }

    public function test_muestra_los_equipos_del_piso_los_externos_conectados_y_sus_cables(): void
    {
        $this->registrarEn($this->sala, $this->modeloDe('Rack', 'APC', 'AR3100', []), ['nombre' => 'RK-01', 'capacidad_rack_u' => 42]);
        $this->registrarEn($this->laboratorio, $this->modeloDe('Laptop', 'Dell', 'Latitude', []), ['nombre' => 'LAP-SUELTA']);
        $id = $this->conectar($this->switch, 'Gi0/1', $this->pc, 'eth0');

        $diagrama = $this->getJson($this->url())->assertOk()->json('data');
        $nodos = collect($diagrama['nodos'])->keyBy('nombre');

        // El rack no tiene puertos; la laptop no conectada es de otro piso.
        $this->assertEqualsCanonicalizing(['SW-01', 'PC-LAB'], $nodos->keys()->all());
        $this->assertFalse($nodos['SW-01']['externo']);
        $this->assertTrue($nodos['PC-LAB']['externo']);
        $this->assertSame([1, 3], [$nodos['SW-01']['nivel'], $nodos['PC-LAB']['nivel']]);
        $this->assertSame($id, $diagrama['cables'][0]['id']);
        $this->assertSame(['Gi0/1', 'eth0'], [$diagrama['cables'][0]['a']['puerto'], $diagrama['cables'][0]['b']['puerto']]);
        $this->assertTrue($diagrama['puede_conectar']);
        // Puertos con su ocupación, para dibujarlos (Gi0/1 ocupado, Gi0/2 libre).
        $this->assertSame(
            [['Gi0/1', ['unica']], ['Gi0/2', []]],
            array_map(fn ($p) => [$p['nombre'], $p['caras_ocupadas']], $nodos['SW-01']['puertos']),
        );
        $this->assertSame('Piso 1', $diagrama['piso']['nombre']);

        // Desconectado: el externo deja de aparecer.
        $this->postJson("/api/conexiones/{$id}/desconectar")->assertOk();
        $this->getJson($this->url())->assertJsonCount(1, 'data.nodos')->assertJsonCount(0, 'data.cables');
    }

    public function test_el_orden_de_equipos_y_cables_no_cambia_al_editarlos(): void
    {
        $this->conectar($this->switch, 'Gi0/1', $this->pc, 'eth0');
        $orden = fn () => array_map(fn (string $k) => $this->getJson($this->url())->json("data.{$k}.*.id"), ['nodos', 'cables']);
        $antes = $orden();
        // Cualquier cambio mueve la fila en la base; si el orden cambiara, los dobleces se dibujarían al revés.
        DB::table('dispositivos')->where('id', $antes[0][0])->update(['updated_at' => now()]);

        $this->assertSame($antes, $orden());
        $this->assertSame(collect($antes[0])->sort()->values()->all(), $antes[0]);
    }

    public function test_la_topologia_del_piso_agrupa_los_equipos_de_sus_ambientes_y_solo_los_que_el_usuario_ve(): void
    {
        $oficina = $this->sala->piso->ambientes()->create(['nombre' => 'Oficina', 'tipo_ambiente_id' => $this->sala->tipo_ambiente_id]);
        $impresora = $this->registrarEn($oficina, $this->modeloDe('PC de escritorio', 'Dell', 'Optiplex', [['eth0', 'cobre']]), ['nombre' => 'PC-OF']);
        $this->conectar($this->switch, 'Gi0/1', $impresora, 'eth0');
        $this->conectar($this->switch, 'Gi0/2', $this->pc, 'eth0');
        $url = "/api/topologia/pisos/{$this->sala->piso_id}/fisico";

        $diagrama = $this->getJson($url)->assertOk()->json('data');
        $nodos = collect($diagrama['nodos'])->keyBy('nombre');

        $this->assertSame(['Oficina', 'Sala de servidores', 'Áreas comunes'], array_column($diagrama['ambientes'], 'nombre'));
        $this->assertSame([false, false, true], [$nodos['SW-01']['externo'], $nodos['PC-OF']['externo'], $nodos['PC-LAB']['externo']]);
        $this->assertNull($nodos['SW-01']['rack_id']);
        $this->assertCount(2, $diagrama['cables']);

        // Quien solo ve la sala no recibe la oficina ni los datos de sus equipos (RN-27).
        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->sala->id));
        $diagrama = $this->getJson($url)->assertOk()->json('data');
        $this->assertSame(['Sala de servidores'], array_column($diagrama['ambientes'], 'nombre'));
        $this->assertFalse(collect($diagrama['nodos'])->firstWhere('id', $impresora->id)['visible']);
    }

    public function test_quien_no_gestiona_conexiones_lo_ve_sin_cablear_y_los_externos_fuera_de_su_ambito_no_muestran_datos(): void
    {
        $this->conectar($this->switch, 'Gi0/1', $this->pc, 'eth0');
        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->sala->id));

        $diagrama = $this->getJson($this->url())->assertOk()->json('data');
        $externo = collect($diagrama['nodos'])->firstWhere('id', $this->pc->id);
        $this->assertFalse($diagrama['puede_conectar']);
        $this->assertSame(['Equipo de otro ámbito', null, false], [$externo['nombre'], $externo['ubicacion'], $externo['visible']]);
        $this->assertSame([], $externo['puertos']);

        $this->getJson($this->url($this->laboratorio))->assertForbidden();
    }
}
