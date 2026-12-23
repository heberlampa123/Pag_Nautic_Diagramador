<?php

namespace Tests\Feature\Modulos\Infraestructura;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class DispositivosEnPlanoTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $laboratorio;

    private Ambiente $oficina;

    private Ambiente $areaComun;

    private Piso $piso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->laboratorio = $this->ambiente('Laboratorio 3', 2);
        $this->piso = $this->laboratorio->piso;
        $this->oficina = app(ServicioInfraestructura::class)->crearAmbiente($this->piso, [
            'nombre' => 'Oficina', 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
        ]);
        $this->areaComun = $this->piso->ambientes()->where('es_area_comun', true)->sole();
    }

    private function url(): string
    {
        return "/api/infraestructura/pisos/{$this->piso->id}/plano";
    }

    private function modelo(string $tipo): ModeloDispositivo
    {
        return $this->modeloDe($tipo, 'Marca', "Modelo {$tipo}", $tipo === 'Rack' ? [] : [['P1', 'cobre']], $tipo === 'Switch' ? 1 : null);
    }

    public function test_cada_dispositivo_aparece_en_su_ambiente_o_suelto_en_el_area_comun_con_su_capa(): void
    {
        $switch = $this->registrarEn($this->laboratorio, $this->modelo('Switch'), ['nombre' => 'SW-01']);
        $ap = $this->registrarEn($this->areaComun, $this->modelo('Access point'), ['nombre' => 'AP-PASILLO']);
        $rack = $this->registrarEn($this->laboratorio, $this->modelo('Rack'), ['nombre' => 'RK-01', 'capacidad_rack_u' => 42]);
        $this->registrarEn($this->laboratorio, $this->modelo('PC de escritorio'), ['nombre' => 'PC-01']);
        $this->crearTipoRoseta();
        $this->registrarEn($this->laboratorio, $this->modelo('Punto de red (roseta)'), ['nombre' => 'PR-01']);
        $this->putJson("/api/dispositivos/{$switch->id}/montaje", ['rack_id' => $rack->id, 'posicion_rack_u' => 1, 'motivo' => 'Ordenar'])->assertOk();
        $this->registrarEn($this->ambiente('Otro piso', 3), $this->modelo('Laptop'), ['nombre' => 'LAP-OTRO']);

        $plano = $this->getJson($this->url())->assertOk()->json('data');
        $dispositivos = collect($plano['dispositivos'])->keyBy('nombre');

        // El switch montado va con su rack; el del otro piso no aparece (RN-25, RN-27).
        $this->assertEqualsCanonicalizing(['AP-PASILLO', 'PC-01', 'PR-01', 'RK-01'], $dispositivos->keys()->all());
        $this->assertTrue($dispositivos['AP-PASILLO']['en_area_comun']);
        $this->assertSame($this->laboratorio->id, $dispositivos['PC-01']['ambiente_id']);
        $this->assertSame(['red', 'equipos', 'puntos', 'racks'], [
            $dispositivos['AP-PASILLO']['capa'], $dispositivos['PC-01']['capa'], $dispositivos['PR-01']['capa'], $dispositivos['RK-01']['capa'],
        ]);
        $this->assertSame(1, $dispositivos['RK-01']['montados_count']);
        $this->assertNull($dispositivos['PC-01']['x']);
        // Al alejar el zoom se muestra el conteo por ambiente: incluye los montados.
        $this->assertSame(4, collect($plano['ambientes'])->firstWhere('nombre', 'Laboratorio 3')['dispositivos_count']);
        $this->assertSame($ap->ambiente_id, $plano['area_comun_id']);
    }

    public function test_mover_un_equipo_dentro_de_su_ambiente_no_es_un_cambio_de_ubicacion(): void
    {
        $pc = $this->registrarEn($this->laboratorio, $this->modelo('PC de escritorio'));

        $this->putJson($this->url(), ['version' => 0, 'ambientes' => [], 'dispositivos' => [['id' => $pc->id, 'x' => 30, 'y' => 60]]])
            ->assertOk()
            ->assertJsonPath('data.dispositivos.0.x', 30)
            ->assertJsonPath('data.dispositivos.0.y', 60);

        $this->assertSame($this->laboratorio->id, $pc->fresh()->ambiente_id);
        $this->assertDatabaseMissing('eventos_dispositivo', ['dispositivo_id' => $pc->id, 'tipo_evento' => 'cambio_ubicacion']);
        $this->assertDatabaseMissing('auditorias', ['auditable_tipo' => 'dispositivo', 'auditable_id' => $pc->id, 'evento' => 'actualizado']);
    }

    public function test_llevarlo_a_otro_contenedor_es_un_cambio_de_ubicacion_con_motivo_y_su_nueva_posicion(): void
    {
        $pc = $this->registrarEn($this->laboratorio, $this->modelo('PC de escritorio'));
        $pc->forceFill(['plano_x' => 10, 'plano_y' => 10])->save();

        $this->putJson("/api/dispositivos/{$pc->id}/ubicacion", ['ambiente_id' => $this->oficina->id, 'motivo' => 'Reasignación', 'plano_x' => 70])
            ->assertJsonValidationErrors(['plano_y']);
        $this->putJson("/api/dispositivos/{$pc->id}/ubicacion", ['ambiente_id' => $this->oficina->id, 'motivo' => 'Reasignación', 'plano_x' => 70, 'plano_y' => 40])
            ->assertOk();
        $this->assertSame([$this->oficina->id, 70, 40], [$pc->fresh()->ambiente_id, $pc->fresh()->plano_x, $pc->fresh()->plano_y]);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $pc->id, 'tipo_evento' => 'cambio_ubicacion', 'motivo' => 'Reasignación']);

        // Sin posición (desde la ficha): se recoloca en el plano.
        $this->putJson("/api/dispositivos/{$pc->id}/ubicacion", ['ambiente_id' => $this->areaComun->id, 'motivo' => 'Pasillo'])->assertOk();
        $this->assertNull($pc->fresh()->plano_x);
    }

    public function test_no_guarda_posiciones_de_dispositivos_de_otro_piso_ni_montados(): void
    {
        $ajeno = $this->registrarEn($this->ambiente('Otro', 3), $this->modelo('Laptop'));
        $this->putJson($this->url(), ['version' => 0, 'ambientes' => [], 'dispositivos' => [['id' => $ajeno->id, 'x' => 0, 'y' => 0]]])
            ->assertJsonValidationErrors(['dispositivos' => 'Uno de los dispositivos no está en este piso o está montado en un rack.']);
        $this->assertNull(Dispositivo::find($ajeno->id)->plano_x);
    }
}
