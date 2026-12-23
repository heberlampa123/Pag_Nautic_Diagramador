<?php

namespace Tests\Feature\Modulos\Organizacion;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizacionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/organizacion';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    private function conRol(string $rol): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $this->rolId($rol), 'ambito_tipo' => 'institucion']);

        return $usuario;
    }

    private function unidad(string $nombre, ?int $padreId = null): int
    {
        return $this->postJson(self::URL.'/unidades', ['nombre' => $nombre, 'padre_id' => $padreId])->assertCreated()->json('data.id');
    }

    public function test_registra_unidades_jerarquicas_y_las_audita(): void
    {
        $facultad = $this->unidad('Área de Ingeniería');
        $carrera = $this->unidad('Ingeniería de Sistemas', $facultad);

        $this->getJson(self::URL.'/unidades')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $carrera, 'padre_id' => $facultad])
            ->assertJsonFragment(['id' => $facultad, 'subunidades_count' => 1]);
        $this->assertTrue(Auditoria::where('auditable_tipo', 'unidad_organizacional')->where('evento', 'creado')->exists());
    }

    public function test_valida_nombre_por_nivel_codigo_unico_y_ciclos(): void
    {
        $a = $this->unidad('Rectorado');
        $b = $this->unidad('UTIC', $a);
        $c = $this->unidad('Soporte', $b);

        $this->postJson(self::URL.'/unidades', ['nombre' => 'Rectorado'])->assertJsonValidationErrors('nombre');
        $this->postJson(self::URL.'/unidades', ['nombre' => 'Soporte'])->assertCreated(); // otro nivel
        $this->putJson(self::URL."/unidades/{$a}", ['nombre' => 'Rectorado', 'codigo' => 'REC'])->assertOk();
        $this->postJson(self::URL.'/unidades', ['nombre' => 'X', 'codigo' => 'REC'])->assertJsonValidationErrors('codigo');

        // Rectorado no puede depender de Soporte, que depende de él.
        $this->putJson(self::URL."/unidades/{$a}", ['nombre' => 'Rectorado', 'padre_id' => $c])->assertJsonValidationErrors('padre_id');
        $this->putJson(self::URL."/unidades/{$a}", ['nombre' => 'Rectorado', 'padre_id' => $a])->assertJsonValidationErrors('padre_id');
    }

    public function test_desactivar_unidad_exige_reasignar_lo_que_depende_de_ella(): void
    {
        $padre = $this->unidad('Dirección Administrativa');
        $hija = $this->unidad('Activos Fijos', $padre);
        $custodio = $this->postJson(self::URL.'/custodios', ['unidad_organizacional_id' => $hija, 'nombre_completo' => 'Ana Quispe'])->json('data.id');

        $this->postJson(self::URL."/unidades/{$padre}/desactivar")->assertJsonValidationErrors('unidad');
        $this->postJson(self::URL."/unidades/{$hija}/desactivar")->assertJsonValidationErrors('unidad');

        $this->postJson(self::URL."/custodios/{$custodio}/desactivar")->assertOk()->assertJsonPath('data.activo', false);
        $this->postJson(self::URL."/unidades/{$hija}/desactivar")->assertOk();
        $this->postJson(self::URL."/unidades/{$padre}/desactivar")->assertOk();

        // No se crean custodios ni subunidades en una unidad inactiva, y se reactiva en orden.
        $this->postJson(self::URL.'/custodios', ['unidad_organizacional_id' => $hija, 'nombre_completo' => 'Luis'])->assertJsonValidationErrors('unidad_organizacional_id');
        $this->postJson(self::URL.'/unidades', ['nombre' => 'Nueva', 'padre_id' => $padre])->assertJsonValidationErrors('padre_id');
        $this->postJson(self::URL."/custodios/{$custodio}/activar")->assertJsonValidationErrors('custodio');
        $this->postJson(self::URL."/unidades/{$hija}/activar")->assertJsonValidationErrors('unidad');
        $this->postJson(self::URL."/unidades/{$padre}/activar")->assertOk();
        $this->postJson(self::URL."/unidades/{$hija}/activar")->assertOk();
        $this->postJson(self::URL."/custodios/{$custodio}/activar")->assertOk();
    }

    public function test_custodios_se_buscan_filtran_y_cambian_de_unidad(): void
    {
        $utic = $this->unidad('UTIC');
        $rrhh = $this->unidad('Recursos Humanos');
        $id = $this->postJson(self::URL.'/custodios', ['unidad_organizacional_id' => $utic, 'nombre_completo' => 'Juan Mamani', 'cargo' => 'Técnico'])->json('data.id');
        $this->postJson(self::URL.'/custodios', ['unidad_organizacional_id' => $rrhh, 'nombre_completo' => 'Rosa Choque'])->assertCreated();

        $this->getJson(self::URL.'/custodios?buscar=mamani')->assertJsonCount(1, 'data')->assertJsonPath('data.0.unidad.nombre', 'UTIC');
        $this->getJson(self::URL."/custodios?unidad_id={$rrhh}")->assertJsonCount(1, 'data');
        $this->putJson(self::URL."/custodios/{$id}", ['unidad_organizacional_id' => $rrhh, 'nombre_completo' => 'Juan Mamani'])
            ->assertOk()->assertJsonPath('data.unidad.id', $rrhh)->assertJsonPath('data.cargo', null);
        $this->assertSame($rrhh, Custodio::find($id)->unidad_organizacional_id);
    }

    public function test_el_ambiente_tiene_unidad_responsable_activa(): void
    {
        $utic = $this->unidad('UTIC');
        $servicio = app(ServicioInfraestructura::class);
        $sede = $servicio->crearSede(['nombre' => 'Central', 'codigo' => 'C']);
        $piso = $servicio->crearPiso($servicio->crearEdificio($sede, ['nombre' => 'A', 'codigo' => 'A']), ['nombre' => 'PB', 'nivel' => 0]);
        $oficina = TipoAmbiente::where('nombre', 'Oficina')->value('id');

        $this->postJson("/api/infraestructura/pisos/{$piso->id}/ambientes", ['nombre' => 'Of. UTIC', 'tipo_ambiente_id' => $oficina, 'unidad_organizacional_id' => $utic])
            ->assertCreated()->assertJsonPath('data.unidad.nombre', 'UTIC');

        $this->getJson(self::URL."/unidades/{$utic}/ambientes")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Of. UTIC')->assertJsonPath('data.0.lugar', 'PB · A · Central');

        // Con un ambiente a cargo, la unidad no se desactiva.
        $this->postJson(self::URL."/unidades/{$utic}/desactivar")->assertJsonValidationErrors('unidad');

        $inactiva = $this->unidad('Antigua');
        UnidadOrganizacional::find($inactiva)->forceFill(['activo' => false])->save();
        $this->postJson("/api/infraestructura/pisos/{$piso->id}/ambientes", ['nombre' => 'Otro', 'tipo_ambiente_id' => $oficina, 'unidad_organizacional_id' => $inactiva])
            ->assertJsonValidationErrors('unidad_organizacional_id');
    }

    public function test_custodios_de_un_edificio_son_los_de_las_unidades_que_lo_ocupan(): void
    {
        $utic = $this->unidad('UTIC');
        $rrhh = $this->unidad('Recursos Humanos');
        $servicio = app(ServicioInfraestructura::class);
        $sede = $servicio->crearSede(['nombre' => 'Central', 'codigo' => 'C']);
        $oficina = TipoAmbiente::where('nombre', 'Oficina')->value('id');
        $edificios = [];
        foreach (['A' => $utic, 'B' => $rrhh] as $codigo => $unidad) {
            $edificios[$codigo] = $servicio->crearEdificio($sede, ['nombre' => $codigo, 'codigo' => $codigo]);
            $piso = $servicio->crearPiso($edificios[$codigo], ['nombre' => 'PB', 'nivel' => 0]);
            $this->postJson("/api/infraestructura/pisos/{$piso->id}/ambientes", ['nombre' => 'Oficina', 'tipo_ambiente_id' => $oficina, 'unidad_organizacional_id' => $unidad])->assertCreated();
        }
        $this->postJson(self::URL.'/custodios', ['unidad_organizacional_id' => $utic, 'nombre_completo' => 'Juan Mamani'])->assertCreated();
        $this->postJson(self::URL.'/custodios', ['unidad_organizacional_id' => $rrhh, 'nombre_completo' => 'Rosa Choque'])->assertCreated();

        $this->getJson(self::URL."/custodios?edificio_id={$edificios['A']->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nombre_completo', 'Juan Mamani');
    }

    public function test_solo_el_administrador_gestiona_y_los_custodios_son_privados(): void
    {
        $this->unidad('UTIC');
        $this->actingAs($this->conRol('Encargado de red'));
        $this->getJson(self::URL.'/unidades')->assertOk();
        $this->getJson(self::URL.'/custodios')->assertOk(); // los asigna a dispositivos
        $this->postJson(self::URL.'/unidades', [])->assertForbidden();
        $this->postJson(self::URL.'/custodios', [])->assertForbidden();

        $this->actingAs($this->conRol('Consulta'));
        $this->getJson(self::URL.'/unidades')->assertOk();
        $this->getJson(self::URL.'/custodios')->assertForbidden();
        $custodio = Custodio::create(['unidad_organizacional_id' => UnidadOrganizacional::value('id'), 'nombre_completo' => 'Ana Quispe']);
        $this->getJson(self::URL."/custodios/{$custodio->id}")->assertForbidden();
    }
}
