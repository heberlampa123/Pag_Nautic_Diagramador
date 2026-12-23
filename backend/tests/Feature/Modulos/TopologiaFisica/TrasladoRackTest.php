<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Un rack con puertos conectados se mueve en su ambiente y a otro ambiente de su piso (con motivo), pero no a otro piso. */
class TrasladoRackTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $shaft;

    private Dispositivo $rack;

    private Dispositivo $switch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->shaft = $this->ambiente('Shaft P1', 1);
        $this->rack = $this->registrarEn($this->shaft, $this->modeloDe('Rack', 'APC', 'NetShelter', []), ['nombre' => 'RK-P1', 'capacidad_rack_u' => 12]);
        $this->switch = $this->registrarEn($this->shaft, $this->modeloDe('Switch', 'Cisco', 'C9200', [['Gi1', 'cobre']], 1), [
            'nombre' => 'SW-P1', 'rack_id' => $this->rack->id, 'posicion_rack_u' => 1,
        ]);
    }

    private function trasladar(Ambiente $destino)
    {
        return $this->putJson("/api/dispositivos/{$this->rack->id}/ubicacion", ['ambiente_id' => $destino->id, 'motivo' => 'Reorganización', 'rack_id' => null]);
    }

    public function test_con_puertos_conectados_cambia_de_ambiente_en_su_piso_pero_no_de_piso(): void
    {
        $pc = $this->registrarEn($this->shaft, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['Gi1', 'cobre']]), ['nombre' => 'PC-01']);
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $this->switch->interfaces()->value('id'), 'cara' => null],
            'b' => ['interfaz_id' => $pc->interfaces()->value('id'), 'cara' => null],
        ])->assertCreated();

        $this->putJson("/api/infraestructura/pisos/{$this->shaft->piso_id}/plano", ['version' => 0, 'ambientes' => [], 'dispositivos' => [['id' => $this->rack->id, 'x' => 40, 'y' => 50]]])
            ->assertOk();
        $this->trasladar($this->ambiente('Shaft P2', 2))->assertJsonValidationErrors(['ambiente_id' => 'puertos conectados']);
        $this->assertSame($this->shaft->id, $this->switch->fresh()->ambiente_id);

        // Otro ambiente del mismo piso: sí, con sus equipos.
        $aula = $this->shaft->piso->ambientes()->create(['nombre' => 'Aula 101', 'tipo_ambiente_id' => $this->shaft->tipo_ambiente_id]);
        $this->trasladar($aula)->assertOk();
        $this->assertSame($aula->id, $this->switch->fresh()->ambiente_id);
    }

    public function test_con_todos_los_puertos_libres_se_lleva_a_otro_piso_con_sus_equipos(): void
    {
        $destino = $this->ambiente('Shaft P2', 2);

        $this->trasladar($destino)->assertOk()->assertJsonPath('data.ubicacion.ambiente_id', $destino->id);
        $this->assertSame($destino->id, $this->switch->fresh()->ambiente_id);
    }
}
