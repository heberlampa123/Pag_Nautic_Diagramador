<?php

namespace Tests\Feature\Modulos\Dispositivos;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class CicloVidaTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/dispositivos';

    private Usuario $admin;

    private Ambiente $origen;

    private Ambiente $destino;

    private Dispositivo $switch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->admin = $this->conRol('Administrador del sistema'));
        $this->origen = $this->ambiente('Laboratorio 1', 1);
        $this->destino = $this->ambiente('Laboratorio 2', 2);
        $this->switch = $this->registrarEn($this->origen, $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960', unidades: 1), ['nombre' => 'SW-01']);
    }

    private function rack(Ambiente $ambiente, string $nombre = 'RK-01'): Dispositivo
    {
        static $n = 0;

        return $this->registrarEn($ambiente, $this->modeloDe('Rack', 'APC', 'NetShelter '.++$n, []), ['nombre' => $nombre, 'capacidad_rack_u' => 12]);
    }

    private function cambiar(string $que, array $datos, ?Dispositivo $dispositivo = null)
    {
        return $this->putJson(self::URL.'/'.($dispositivo ?? $this->switch)->id."/{$que}", $datos + ['motivo' => 'Reorganización']);
    }

    public function test_cambia_de_ambiente_y_se_monta_en_un_rack_del_destino_con_evento(): void
    {
        $rack = $this->rack($this->destino);

        $this->cambiar('ubicacion', ['ambiente_id' => $this->destino->id, 'rack_id' => $rack->id, 'posicion_rack_u' => 3])
            ->assertOk()
            ->assertJsonPath('data.ubicacion.ambiente_id', $this->destino->id)
            ->assertJsonPath('data.ubicacion.edificio_id', $this->destino->piso->edificio_id)
            ->assertJsonPath('data.montaje.texto', 'U3');

        $this->assertDatabaseHas('eventos_dispositivo', [
            'dispositivo_id' => $this->switch->id, 'tipo_evento' => 'cambio_ubicacion', 'motivo' => 'Reorganización',
            'ambiente_origen_id' => $this->origen->id, 'ambiente_destino_id' => $this->destino->id, 'realizado_por' => $this->admin->id,
        ]);
        $this->getJson(self::URL."/{$this->switch->id}/eventos")
            ->assertJsonPath('data.0.tipo_evento', 'cambio_ubicacion')
            ->assertJsonPath('data.0.ambiente_origen', 'Edificio B / Piso 1 / Laboratorio 1')
            ->assertJsonPath('data.0.datos.rack_nuevo.posicion', 3)
            ->assertJsonPath('data.1.tipo_evento', 'alta');
    }

    public function test_valida_el_destino_y_el_motivo(): void
    {
        $this->cambiar('ubicacion', ['ambiente_id' => $this->origen->id])
            ->assertJsonValidationErrors(['ambiente_id' => 'El dispositivo ya está en esa ubicación.']);
        $this->cambiar('ubicacion', ['ambiente_id' => $this->destino->id, 'motivo' => ''])
            ->assertJsonValidationErrors(['motivo' => 'Indique el motivo.']);
        $this->cambiar('ubicacion', ['ambiente_id' => $this->destino->id, 'rack_id' => $this->rack($this->origen)->id, 'posicion_rack_u' => 1])
            ->assertJsonValidationErrors(['rack_id' => 'El rack está en otro ambiente: el equipo toma la ubicación del rack.']);
    }

    public function test_al_trasladar_un_rack_sus_equipos_van_con_el(): void
    {
        $rack = $this->rack($this->origen);
        $this->putJson(self::URL."/{$this->switch->id}/montaje", ['rack_id' => $rack->id, 'posicion_rack_u' => 5, 'motivo' => 'Ordenar']);

        $this->cambiar('ubicacion', ['ambiente_id' => $this->destino->id], $rack)->assertOk();

        $this->assertSame($this->destino->id, $this->switch->fresh()->ambiente_id);
        $this->assertSame($rack->id, $this->switch->fresh()->rack_id);
        $this->assertSame(
            'Traslado del rack RK-01: Reorganización',
            $this->switch->eventos()->where('tipo_evento', 'cambio_ubicacion')->latest('id')->value('motivo'),
        );
    }

    public function test_trasladar_exige_permiso_en_origen_y_destino(): void
    {
        $this->actingAs($this->conRol(self::OPERADOR, 'ambiente', $this->origen->id));
        $this->cambiar('ubicacion', ['ambiente_id' => $this->destino->id])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tiene permiso en el ambiente de destino: solicite un permiso excepcional.');

        $this->actingAs($this->conRol(self::OPERADOR, 'ambiente', $this->destino->id));
        $this->cambiar('ubicacion', ['ambiente_id' => $this->destino->id])->assertForbidden();
        $this->cambiar('estado', ['estado' => 'averiado'])->assertForbidden();

        $this->actingAs($this->conRol('Consulta'));
        $this->cambiar('custodio', ['custodio_id' => null])->assertForbidden();
    }

    public static function transiciones(): array
    {
        return [
            'en uso → averiado' => [['averiado'], true],
            'en uso → almacén → uso' => [['en_almacen', 'en_uso'], true],
            'averiado → en uso' => [['averiado', 'en_uso'], 'De «Averiado» solo puede pasar a En mantenimiento o Dado de baja.'],
            'almacén → mantenimiento' => [['en_almacen', 'en_mantenimiento'], 'De «En almacén» solo puede pasar a En uso o Dado de baja.'],
        ];
    }

    #[DataProvider('transiciones')]
    public function test_solo_permite_las_transiciones_de_la_rn_33(array $estados, bool|string $resultado): void
    {
        $ultimo = array_pop($estados);
        foreach ($estados as $estado) {
            $this->cambiar('estado', ['estado' => $estado])->assertOk();
        }

        $respuesta = $this->cambiar('estado', ['estado' => $ultimo]);
        if ($resultado === true) {
            $respuesta->assertOk()->assertJsonPath('data.estado', $ultimo);
            $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $this->switch->id, 'tipo_evento' => 'cambio_estado', 'estado_nuevo' => $ultimo]);
        } else {
            $respuesta->assertJsonValidationErrors(['estado' => $resultado]);
        }
    }

    public function test_la_baja_es_final_desmonta_y_libera_conexiones_e_ip(): void
    {
        $rack = $this->rack($this->origen);
        $this->putJson(self::URL."/{$this->switch->id}/montaje", ['rack_id' => $rack->id, 'posicion_rack_u' => 5, 'motivo' => 'Ordenar']);
        $conexion = $this->conectar($this->switch);

        $this->cambiar('estado', ['estado' => 'dado_de_baja', 'referencia_baja' => 'AF-2026-15'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'dado_de_baja')
            ->assertJsonPath('data.montaje', null)
            ->assertJsonPath('data.referencia_baja', 'AF-2026-15')
            ->assertJsonPath('data.puede_operar', false)
            ->assertJsonPath('data.estados_siguientes', []);

        $this->assertNotNull(DB::table('conexiones')->where('id', $conexion)->value('fin_en'));
        $this->assertFalse(DB::table('extremos_conexion')->where('conexion_id', $conexion)->where('activo', true)->exists());
        // jsonb no conserva el orden de las claves
        $this->assertEquals(
            ['rack_anterior' => ['id' => $rack->id, 'nombre' => 'RK-01', 'posicion' => 5, 'unidades' => 1], 'conexiones_cerradas' => 1, 'ip_liberadas' => 0],
            $this->switch->eventos()->where('tipo_evento', 'cambio_estado')->value('datos'),
        );
        $this->cambiar('estado', ['estado' => 'en_uso'])
            ->assertJsonValidationErrors(['dispositivo' => 'El dispositivo está dado de baja y no se modifica.']);
    }

    public function test_un_rack_con_equipos_no_se_da_de_baja_y_la_referencia_solo_va_en_la_baja(): void
    {
        $rack = $this->rack($this->origen);
        $this->putJson(self::URL."/{$this->switch->id}/montaje", ['rack_id' => $rack->id, 'posicion_rack_u' => 1, 'motivo' => 'Ordenar']);

        $this->cambiar('estado', ['estado' => 'dado_de_baja'], $rack)
            ->assertJsonValidationErrors(['estado' => 'Tiene equipos montados: desmóntelos o trasládelos primero.']);
        $this->cambiar('estado', ['estado' => 'averiado', 'referencia_baja' => 'AF-1'])
            ->assertJsonValidationErrors(['referencia_baja' => 'La referencia del trámite solo se indica en la baja.']);
    }

    public function test_cambia_el_custodio_con_evento_y_no_desactiva_a_quien_tiene_dispositivos(): void
    {
        $ana = $this->custodio('Ana Quispe');
        $luis = $this->custodio('Luis Mamani');
        $inactivo = $this->custodio('Rosa Choque', activo: false);

        $this->cambiar('custodio', ['custodio_id' => $inactivo->id])
            ->assertJsonValidationErrors(['custodio_id' => 'El custodio no existe o está inactivo.']);
        $this->cambiar('custodio', ['custodio_id' => $ana->id])->assertOk()->assertJsonPath('data.custodio.nombre_completo', 'Ana Quispe');
        $this->cambiar('custodio', ['custodio_id' => $ana->id])
            ->assertJsonValidationErrors(['custodio_id' => 'Ya está a cargo de ese custodio.']);
        $this->cambiar('custodio', ['custodio_id' => $luis->id])->assertOk();

        $this->getJson(self::URL."/{$this->switch->id}/eventos")
            ->assertJsonPath('data.0.custodio_anterior', 'Ana Quispe')
            ->assertJsonPath('data.0.custodio_nuevo', 'Luis Mamani');
        $this->postJson("/api/organizacion/custodios/{$luis->id}/desactivar")
            ->assertJsonValidationErrors(['custodio' => 'Tiene dispositivos a su cargo: asígnelos a otro custodio primero.']);
        $this->assertTrue(Custodio::find($luis->id)->activo);

        // Sus detalles cuentan y listan los equipos a su cargo, sin los dados de baja.
        $this->getJson("/api/organizacion/custodios/{$luis->id}")->assertOk()->assertJsonPath('data.equipos_count', 1);
        $this->getJson('/api/organizacion/custodios?buscar=luis')->assertJsonPath('data.0.equipos_count', 1);
        $this->getJson(self::URL."?custodio_id={$luis->id}&vigentes=1")->assertJsonCount(1, 'data');
        $this->switch->refresh()->forceFill(['estado' => 'dado_de_baja'])->save();
        $this->getJson("/api/organizacion/custodios/{$luis->id}")->assertJsonPath('data.equipos_count', 0);
        $this->getJson(self::URL."?custodio_id={$luis->id}&vigentes=1")->assertJsonCount(0, 'data');
    }

    public function test_soporte_opera_en_su_ambito_sin_ver_custodios_en_el_historial(): void
    {
        $this->cambiar('custodio', ['custodio_id' => $this->custodio()->id])->assertOk();

        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->origen->id));
        $this->getJson(self::URL."/{$this->switch->id}/eventos")
            ->assertOk()
            ->assertJsonMissingPath('data.0.custodio_nuevo');

        $this->actingAs($this->conRol(self::OPERADOR, 'ambiente', $this->origen->id));
        $this->cambiar('estado', ['estado' => 'en_mantenimiento'])->assertOk();
    }

    /** Conexión vigente entre un puerto del dispositivo y otro equipo. */
    private function conectar(Dispositivo $dispositivo): int
    {
        $otro = $this->registrarEn($this->origen, $this->modeloDe('Router', 'Cisco', 'ISR'));
        $tipoCable = DB::table('tipos_cable')->value('id') ?? DB::table('tipos_cable')->insertGetId(['nombre' => 'UTP', 'medio' => 'cobre']);
        $conexion = DB::table('conexiones')->insertGetId(['tipo_cable_id' => $tipoCable, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['a', $dispositivo], ['b', $otro]] as [$extremo, $equipo]) {
            DB::table('extremos_conexion')->insert([
                'conexion_id' => $conexion, 'interfaz_id' => $equipo->interfaces()->value('id'), 'extremo' => $extremo,
            ]);
        }

        return $conexion;
    }
}
