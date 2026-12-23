<?php

namespace Tests\Feature\Modulos\Dispositivos;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Equipos registrados sin ubicación: toman ambiente, nombre y estado al soltarlos en el diagramador. */
class PorUbicarTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
    }

    private function porUbicar(): int
    {
        $this->actingAs($this->conRol('Administrador del sistema'));

        return $this->postJson('/api/dispositivos', [
            'modelo_dispositivo_id' => $this->modeloDe('Switch', 'Cisco', 'C1000')->id,
            'numero_serie' => 'FOC123',
        ])->assertCreated()
            ->assertJsonPath('data.ubicacion', null)
            ->assertJsonPath('data.estado', 'en_almacen')
            ->json('data.id');
    }

    public function test_se_registra_sin_ubicacion_y_al_ubicarlo_toma_ambiente_nombre_y_estado(): void
    {
        $id = $this->porUbicar();
        $codigo = Dispositivo::find($id)->codigo_interno;
        $this->assertSame($codigo, Dispositivo::find($id)->nombre);
        $this->getJson('/api/dispositivos?por_ubicar=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);

        $ambiente = $this->ambiente('Aula 101', 1);
        $this->actingAs($this->conRol(self::OPERADOR));
        $respuesta = $this->putJson("/api/dispositivos/{$id}/ubicar", ['ambiente_id' => $ambiente->id, 'plano_x' => 40, 'plano_y' => 60])
            ->assertOk()
            ->assertJsonPath('data.ubicacion.ambiente_id', $ambiente->id)
            ->assertJsonPath('data.estado', 'en_uso');
        $this->assertNotSame($codigo, $respuesta->json('data.nombre'));
        $this->assertDatabaseHas('dispositivos', ['id' => $id, 'plano_x' => 40, 'plano_y' => 60]);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $id, 'tipo_evento' => 'cambio_ubicacion', 'ambiente_destino_id' => $ambiente->id]);

        // Ya ubicado: moverlo es un traslado.
        $this->putJson("/api/dispositivos/{$id}/ubicar", ['ambiente_id' => $ambiente->id])->assertJsonValidationErrors('ambiente_id');
    }

    public function test_un_rack_en_almacen_se_lista_como_gabinete_y_se_ubica_al_soltarlo(): void
    {
        $this->porUbicar();
        $rack = $this->postJson('/api/dispositivos', [
            'modelo_dispositivo_id' => $this->modeloDe('Rack', 'APC', 'NetShelter', [])->id,
            'capacidad_rack_u' => 42,
        ])->assertCreated()->json('data.id');

        // La pestaña «Gabinetes» del diagramador pide solo racks (el switch en almacén no aparece).
        $this->getJson('/api/dispositivos?es_rack=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $rack);

        $ambiente = $this->ambiente('Cuarto de telecomunicaciones', 1);
        $this->putJson("/api/dispositivos/{$rack}/ubicar", ['ambiente_id' => $ambiente->id, 'plano_x' => 20, 'plano_y' => 50])
            ->assertOk()
            ->assertJsonPath('data.ubicacion.ambiente_id', $ambiente->id)
            ->assertJsonPath('data.estado', 'en_uso');
    }

    public function test_desde_el_almacen_se_monta_en_un_rack_en_un_solo_paso_y_si_choca_no_se_ubica(): void
    {
        $this->actingAs($this->conRol('Administrador del sistema'));
        $ambiente = $this->ambiente('Cuarto de telecomunicaciones', 1);
        $rack = $this->postJson('/api/dispositivos', ['modelo_dispositivo_id' => $this->modeloDe('Rack', 'APC', 'NetShelter', [])->id, 'capacidad_rack_u' => 12])->json('data.id');
        $this->putJson("/api/dispositivos/{$rack}/ubicar", ['ambiente_id' => $ambiente->id])->assertOk();
        $modelo = $this->modeloDe('Switch', 'Cisco', 'C9200', unidades: 1)->id;
        $uno = $this->postJson('/api/dispositivos', ['modelo_dispositivo_id' => $modelo])->json('data.id');
        $dos = $this->postJson('/api/dispositivos', ['modelo_dispositivo_id' => $modelo])->json('data.id');

        $this->putJson("/api/dispositivos/{$uno}/ubicar", ['ambiente_id' => $ambiente->id, 'rack_id' => $rack, 'posicion_rack_u' => 10])
            ->assertOk()
            ->assertJsonPath('data.ubicacion.ambiente_id', $ambiente->id)
            ->assertJsonPath('data.montaje.rack.id', $rack)
            ->assertJsonPath('data.montaje.posicion', 10);

        // La U10 ya está ocupada: no se monta ni se ubica.
        $this->putJson("/api/dispositivos/{$dos}/ubicar", ['ambiente_id' => $ambiente->id, 'rack_id' => $rack, 'posicion_rack_u' => 10])
            ->assertJsonValidationErrors('posicion_rack_u');
        $this->assertDatabaseHas('dispositivos', ['id' => $dos, 'ambiente_id' => null, 'rack_id' => null]);
    }

    public function test_quitar_un_equipo_lo_devuelve_al_almacen_y_libera_cables_e_ip(): void
    {
        $this->actingAs($this->conRol('Administrador del sistema'));
        $aula = $this->ambiente('Aula 101', 1);
        $switch = $this->registrarEn($aula, $this->modeloDe('Switch', 'Cisco', 'C1000'), ['nombre' => 'SW-01']);
        $pc = $this->registrarEn($aula, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-01']);
        $unidad = UnidadOrganizacional::create(['nombre' => 'UTIC']);
        $custodio = Custodio::create(['unidad_organizacional_id' => $unidad->id, 'nombre_completo' => 'Ana Quispe']);
        $pc->forceFill(['custodio_id' => $custodio->id, 'modo_ip' => 'estatica', 'direccion_ip' => '10.0.0.5', 'prefijo_ip' => 24, 'plano_x' => 10, 'plano_y' => 10])->save();
        $cable = $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $pc->interfaces()->value('id')],
            'b' => ['interfaz_id' => $switch->interfaces()->where('nombre', 'P1')->value('id')],
        ])->assertCreated()->json('data.id');

        // Con cables, quien no cablea no lo quita.
        $this->actingAs($this->conRol(self::OPERADOR));
        $this->putJson("/api/dispositivos/{$pc->id}/almacen")->assertJsonValidationErrors('dispositivo');
        $this->assertNull(Conexion::find($cable)->fin_en);

        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->putJson("/api/dispositivos/{$pc->id}/almacen", ['motivo' => 'Piso equivocado'])
            ->assertOk()
            ->assertJsonPath('data.ubicacion', null)
            ->assertJsonPath('data.estado', 'en_almacen')
            ->assertJsonPath('data.custodio', null)
            ->assertJsonPath('data.nombre', $pc->codigo_interno);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $pc->id, 'tipo_evento' => 'cambio_custodio', 'custodio_anterior_id' => $custodio->id, 'custodio_nuevo_id' => null]);
        $this->assertDatabaseHas('dispositivos', ['id' => $pc->id, 'direccion_ip' => null, 'modo_ip' => 'dhcp', 'plano_x' => null]);
        $this->assertSame('Piso equivocado', Conexion::find($cable)->motivo_fin);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $switch->id, 'tipo_evento' => 'desconexion']);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $pc->id, 'tipo_evento' => 'cambio_ubicacion', 'ambiente_origen_id' => $aula->id, 'ambiente_destino_id' => null]);

        // Ya en el almacén no hay nada que quitar, y se puede volver a ubicar.
        $this->putJson("/api/dispositivos/{$pc->id}/almacen")->assertJsonValidationErrors('dispositivo');
        $this->putJson("/api/dispositivos/{$pc->id}/ubicar", ['ambiente_id' => $aula->id])->assertOk()->assertJsonPath('data.estado', 'en_uso');
    }

    public function test_un_tecnico_de_soporte_quita_un_equipo_sin_cables_y_el_rol_consulta_no(): void
    {
        $this->actingAs($this->conRol('Administrador del sistema'));
        $pc = $this->registrarEn($this->ambiente('Aula 101', 1), $this->modeloDe('PC de escritorio', 'HP', 'ProDesk'), ['nombre' => 'PC-01']);

        $this->actingAs($this->conRol('Consulta'));
        $this->putJson("/api/dispositivos/{$pc->id}/almacen")->assertForbidden();
        $this->actingAs($this->conRol(self::OPERADOR));
        $this->putJson("/api/dispositivos/{$pc->id}/almacen")->assertOk()->assertJsonPath('data.ubicacion', null);
    }

    public function test_un_rack_con_equipos_montados_no_se_quita(): void
    {
        $this->actingAs($this->conRol('Administrador del sistema'));
        $sala = $this->ambiente('Cuarto de telecomunicaciones', 1);
        $rack = $this->registrarEn($sala, $this->modeloDe('Rack', 'APC', 'NetShelter', []), ['nombre' => 'RACK-01', 'capacidad_rack_u' => 12]);
        $switch = $this->registrarEn($sala, $this->modeloDe('Switch', 'Cisco', 'C1000', unidades: 1), ['nombre' => 'SW-01', 'rack_id' => $rack->id, 'posicion_rack_u' => 3]);

        $this->putJson("/api/dispositivos/{$rack->id}/almacen")->assertJsonValidationErrors('dispositivo');
        $this->putJson("/api/dispositivos/{$switch->id}/almacen")->assertOk()->assertJsonPath('data.montaje', null);
        $this->putJson("/api/dispositivos/{$rack->id}/almacen")->assertOk()->assertJsonPath('data.ubicacion', null);
    }

    public function test_quien_no_opera_equipos_no_ve_ni_ubica_los_por_ubicar(): void
    {
        $id = $this->porUbicar();
        $ambiente = $this->ambiente('Aula 101', 1);

        $this->actingAs($this->conRol('Consulta'));
        $this->getJson('/api/dispositivos?por_ubicar=1')->assertJsonCount(0, 'data');
        $this->getJson("/api/dispositivos/{$id}")->assertForbidden();
        $this->putJson("/api/dispositivos/{$id}/ubicar", ['ambiente_id' => $ambiente->id])->assertForbidden();
    }

    public function test_con_ambiente_el_alta_sigue_pidiendo_nombre_y_estado(): void
    {
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->postJson('/api/dispositivos', [
            'modelo_dispositivo_id' => $this->modeloDe('Switch', 'Cisco', 'C1000')->id,
            'ambiente_id' => $this->ambiente('Aula 101', 1)->id,
        ])->assertJsonValidationErrors(['nombre', 'estado']);
    }
}
