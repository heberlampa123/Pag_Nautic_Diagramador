<?php

namespace Tests\Feature\Modulos\Infraestructura;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InfraestructuraTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/infraestructura';

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->admin = $this->conRol('Administrador del sistema');
        $this->actingAs($this->admin);
    }

    private function conRol(string $rol, string $tipo = 'institucion', ?int $id = null): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $this->rolId($rol), 'ambito_tipo' => $tipo, 'ambito_id' => $id]);

        return $usuario;
    }

    private function tipo(string $nombre): int
    {
        return TipoAmbiente::where('nombre', $nombre)->value('id');
    }

    /** Sede › Edificio › Piso creados por la API. */
    private function estructura(string $edificio = 'Edificio A'): array
    {
        $sede = Sede::firstWhere('codigo', 'CEN')
            ?? Sede::find($this->postJson(self::URL.'/sedes', ['nombre' => 'Campus Central', 'codigo' => 'CEN'])->assertCreated()->json('data.id'));
        $edificioId = $this->postJson(self::URL."/sedes/{$sede->id}/edificios", ['nombre' => $edificio, 'codigo' => substr($edificio, -1)])->assertCreated()->json('data.id');
        $pisoId = $this->postJson(self::URL."/edificios/{$edificioId}/pisos", ['nombre' => 'Planta baja', 'nivel' => 0])->assertCreated()->json('data.id');

        return [$sede, Edificio::find($edificioId), Piso::find($pisoId)];
    }

    public function test_crea_la_jerarquia_y_cada_piso_nace_con_su_area_comun(): void
    {
        [, $edificio, $piso] = $this->estructura();

        $this->postJson(self::URL."/pisos/{$piso->id}/ambientes", ['nombre' => 'Oficina 101', 'tipo_ambiente_id' => $this->tipo('Oficina')])
            ->assertCreated()
            ->assertJsonPath('data.ruta.1.nombre', 'Edificio A')
            ->assertJsonPath('data.ruta.3.nombre', 'Oficina 101');

        $this->getJson(self::URL."/pisos/{$piso->id}/ambientes")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nombre', 'Áreas comunes')
            ->assertJsonPath('data.0.es_area_comun', true);

        $this->getJson(self::URL."/edificios/{$edificio->id}")->assertJsonPath('data.hijos_count', 1);
        $this->assertTrue(Auditoria::where('auditable_tipo', 'piso')->where('evento', 'creado')->exists());
    }

    public function test_un_solo_area_comun_por_piso_y_no_se_modifica(): void
    {
        [, , $piso] = $this->estructura();
        $area = $piso->ambientes()->where('es_area_comun', true)->sole();

        $this->putJson(self::URL."/ambientes/{$area->id}", ['nombre' => 'Pasillo', 'tipo_ambiente_id' => $this->tipo('Oficina')])->assertStatus(422);
        $this->postJson(self::URL."/ambientes/{$area->id}/baja")->assertStatus(422);
        $this->postJson(self::URL."/pisos/{$piso->id}/ambientes", ['nombre' => 'Otro', 'tipo_ambiente_id' => $this->tipo(TipoAmbiente::AREAS_COMUNES)])
            ->assertJsonValidationErrors('tipo_ambiente_id');
        $this->assertSame(1, $piso->ambientes()->where('es_area_comun', true)->count());
    }

    public function test_valida_nombres_y_niveles_unicos_dentro_del_padre(): void
    {
        [$sede, $edificio] = $this->estructura();

        $this->postJson(self::URL.'/sedes', ['nombre' => 'Campus Central', 'codigo' => 'X'])->assertJsonValidationErrors('nombre');
        $this->postJson(self::URL."/sedes/{$sede->id}/edificios", ['nombre' => 'Edificio A', 'codigo' => 'Z'])->assertJsonValidationErrors('nombre');
        $this->postJson(self::URL."/edificios/{$edificio->id}/pisos", ['nombre' => 'Otro', 'nivel' => 0])->assertJsonValidationErrors('nivel');

        // El mismo nombre sí se permite en otro edificio.
        [, , $piso2] = $this->estructura('Edificio B');
        $this->assertSame('Planta baja', $piso2->nombre);
    }

    public function test_un_solo_ambiente_tecnico_principal_por_edificio(): void
    {
        [, , $piso] = $this->estructura();
        $url = self::URL."/pisos/{$piso->id}/ambientes";

        $this->postJson($url, ['nombre' => 'Oficina', 'tipo_ambiente_id' => $this->tipo('Oficina'), 'es_tecnico_principal' => true])
            ->assertJsonValidationErrors('es_tecnico_principal');

        $primero = $this->postJson($url, ['nombre' => 'Sala 1', 'tipo_ambiente_id' => $this->tipo('Sala de servidores'), 'es_tecnico_principal' => true])->json('data.id');
        $segundo = $this->postJson($url, ['nombre' => 'Cuarto 2', 'tipo_ambiente_id' => $this->tipo('Cuarto de telecomunicaciones'), 'es_tecnico_principal' => true])->json('data.id');

        $this->assertFalse(Ambiente::find($primero)->es_tecnico_principal);
        $this->assertTrue(Ambiente::find($segundo)->es_tecnico_principal);
    }

    public function test_baja_solo_sin_contenido_activo_y_reactivacion_en_orden(): void
    {
        [$sede, $edificio, $piso] = $this->estructura();

        $this->postJson(self::URL."/edificios/{$edificio->id}/baja")->assertStatus(422);
        $this->postJson(self::URL."/pisos/{$piso->id}/baja")->assertOk()->assertJsonPath('data.dado_de_baja', true);
        $this->assertTrue($piso->ambientes()->where('es_area_comun', true)->sole()->estaDadoDeBaja());
        $this->postJson(self::URL."/edificios/{$edificio->id}/pisos", ['nombre' => 'Planta baja', 'nivel' => $piso->nivel])
            ->assertJsonValidationErrors(['nivel' => "«{$piso->nombre}» tiene ese nivel y está dado de baja"]);

        $this->postJson(self::URL."/edificios/{$edificio->id}/baja")->assertOk();
        $this->postJson(self::URL."/edificios/{$edificio->id}/pisos")->assertStatus(422);
        $this->getJson(self::URL."/sedes/{$sede->id}/edificios")->assertJsonCount(0, 'data');
        $this->getJson(self::URL."/sedes/{$sede->id}/edificios?bajas=1")->assertJsonCount(1, 'data');

        $this->postJson(self::URL."/pisos/{$piso->id}/reactivar")->assertStatus(422);
        $this->postJson(self::URL."/edificios/{$edificio->id}/reactivar")->assertOk();
        $this->postJson(self::URL."/pisos/{$piso->id}/reactivar")->assertOk();
        $this->assertFalse($piso->ambientes()->where('es_area_comun', true)->sole()->estaDadoDeBaja());
    }

    public function test_el_tecnico_de_redes_gestiona_solo_en_su_ambito(): void
    {
        [$sede, $edificioA, $pisoA] = $this->estructura('Edificio A');
        [, $edificioB] = $this->estructura('Edificio B');
        $tecnico = $this->conRol('Encargado de red', 'edificio', $edificioA->id);
        $this->actingAs($tecnico);

        $this->postJson(self::URL."/pisos/{$pisoA->id}/ambientes", ['nombre' => 'Lab 1', 'tipo_ambiente_id' => $this->tipo('Laboratorio')])->assertCreated();
        $this->postJson(self::URL."/edificios/{$edificioA->id}/pisos", ['nombre' => 'Piso 1', 'nivel' => 1])->assertCreated();
        $this->getJson(self::URL."/edificios/{$edificioA->id}")->assertJsonPath('data.puede_gestionar', true);

        // Fuera de su ámbito: ve (consulta toda la institución) pero no edita.
        $this->getJson(self::URL."/edificios/{$edificioB->id}")->assertOk()->assertJsonPath('data.puede_gestionar', false);
        $this->postJson(self::URL."/edificios/{$edificioB->id}/pisos", ['nombre' => 'X', 'nivel' => 5])->assertForbidden();
        $this->putJson(self::URL."/edificios/{$edificioA->id}", ['nombre' => 'Edificio A', 'codigo' => 'A'])->assertOk();
        $this->postJson(self::URL.'/sedes', ['nombre' => 'Subsede', 'codigo' => 'SUB'])->assertForbidden();
        $this->putJson(self::URL."/sedes/{$sede->id}", ['nombre' => 'X', 'codigo' => 'X'])->assertForbidden();
    }

    public function test_el_rol_consulta_ve_solo_su_ambito_y_el_camino_hasta_el(): void
    {
        [$sede, $edificioA, $pisoA] = $this->estructura('Edificio A');
        [, $edificioB] = $this->estructura('Edificio B');
        $consulta = $this->conRol('Consulta', 'edificio', $edificioA->id);
        $this->actingAs($consulta);

        $this->getJson(self::URL.'/sedes')->assertJsonCount(1, 'data');
        $this->getJson(self::URL."/sedes/{$sede->id}/edificios")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $edificioA->id);
        $this->getJson(self::URL."/edificios/{$edificioA->id}/pisos")->assertJsonCount(1, 'data');
        $this->getJson(self::URL."/pisos/{$pisoA->id}/ambientes")->assertOk();
        $this->getJson(self::URL."/edificios/{$edificioB->id}")->assertForbidden();
        $this->postJson(self::URL."/pisos/{$pisoA->id}/ambientes", ['nombre' => 'X', 'tipo_ambiente_id' => $this->tipo('Oficina')])->assertForbidden();
    }

    public function test_sin_permiso_de_gestion_responde_403_antes_que_422(): void
    {
        $this->actingAs($this->conRol(self::OPERADOR));

        $this->postJson(self::URL.'/sedes', [])->assertForbidden();
        $this->getJson(self::URL.'/sedes')->assertOk();
        $this->getJson(self::URL.'/tipos-ambiente')->assertOk()->assertJsonMissing(['nombre' => 'Áreas comunes']);
    }
}
