<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class RecorridoTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private Ambiente $laboratorio;

    private Dispositivo $switch;

    private Dispositivo $patch;

    private Dispositivo $roseta;

    private Dispositivo $pc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala de servidores', 1);
        $this->laboratorio = $this->ambiente('Laboratorio', 2);
        $this->switch = $this->registrarEn($this->sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre']]), ['nombre' => 'SW-01']);
        $this->patch = $this->registrarEn($this->sala, $this->modeloDe('Patch panel', 'Panduit', 'PP24', [['1', 'cobre']]), ['nombre' => 'PP-01']);
        $this->crearTipoRoseta();
        $this->roseta = $this->registrarEn($this->laboratorio, $this->modeloDe('Punto de red (roseta)', 'Panduit', 'Mini-Com', [['1', 'cobre']]), ['nombre' => 'PR-01']);
        $this->pc = $this->registrarEn($this->laboratorio, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-01']);
    }

    private function conectar(Dispositivo $a, ?string $caraA, Dispositivo $b, ?string $caraB, string $tramo, float $metros): int
    {
        return $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'tramo' => $tramo,
            'longitud_m' => $metros,
            'a' => ['interfaz_id' => $a->interfaces()->value('id'), 'cara' => $caraA],
            'b' => ['interfaz_id' => $b->interfaces()->value('id'), 'cara' => $caraB],
        ])->assertCreated()->json('data.id');
    }

    public function test_pc_roseta_patch_panel_switch_son_cuatro_elementos_y_tres_cables_desde_cualquier_cable(): void
    {
        $parcheo = $this->conectar($this->switch, null, $this->patch, 'frontal', 'parcheo', 1);
        $horizontal = $this->conectar($this->patch, 'posterior', $this->roseta, 'posterior', 'horizontal', 35.5);
        $usuario = $this->conectar($this->roseta, 'frontal', $this->pc, null, 'parcheo', 3);

        $recorrido = $this->getJson("/api/conexiones/{$horizontal}/recorrido")->assertOk()->json('data');

        $nombres = collect($recorrido['elementos'])->pluck('dispositivo.nombre')->all();
        $this->assertContains($nombres, [['SW-01', 'PP-01', 'PR-01', 'PC-01'], ['PC-01', 'PR-01', 'PP-01', 'SW-01']]);
        $this->assertCount(3, $recorrido['cables']);
        $this->assertSame(39.5, $recorrido['longitud_total_m']);
        $this->assertTrue($recorrido['completo']);
        // El patch panel une su cara frontal con la posterior del mismo puerto.
        $pp = collect($recorrido['elementos'])->firstWhere('dispositivo.nombre', 'PP-01');
        $this->assertEqualsCanonicalizing(['frontal', 'posterior'], [$pp['entrada']['cara'], $pp['salida']['cara']]);

        // Desde el cable del usuario se llega a la misma cadena.
        $desdePc = $this->getJson("/api/conexiones/{$usuario}/recorrido")->json('data');
        $this->assertEqualsCanonicalizing([$parcheo, $horizontal, $usuario], collect($desdePc['cables'])->pluck('id')->all());
    }

    public function test_si_falta_un_tramo_el_recorrido_queda_incompleto(): void
    {
        $this->conectar($this->switch, null, $this->patch, 'frontal', 'parcheo', 1);
        $horizontal = $this->conectar($this->patch, 'posterior', $this->roseta, 'posterior', 'horizontal', 30);

        $recorrido = $this->getJson("/api/conexiones/{$horizontal}/recorrido")->assertOk()->json('data');

        $this->assertCount(3, $recorrido['elementos']);
        $this->assertFalse($recorrido['completo']);
    }

    public function test_quien_no_ve_ningun_extremo_no_consulta_el_recorrido(): void
    {
        $id = $this->conectar($this->roseta, 'frontal', $this->pc, null, 'parcheo', 3);
        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->sala->id));

        $this->getJson("/api/conexiones/{$id}/recorrido")->assertForbidden();
    }
}
