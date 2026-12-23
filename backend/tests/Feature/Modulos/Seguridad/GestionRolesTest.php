<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GestionRolesTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermisosSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->admin = Usuario::factory()->create();
        $this->admin->asignacionesRol()->create([
            'rol_id' => Rol::where('nombre', 'Administrador del sistema')->value('id'), 'ambito_tipo' => 'institucion',
        ]);
        $this->actingAs($this->admin);
    }

    public function test_lista_los_roles_con_sus_conteos(): void
    {
        $this->getJson('/api/seguridad/roles')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.es_sistema', true)
            ->assertJsonStructure(['data' => [['permisos_count', 'usuarios_count']]]);
    }

    public function test_cuenta_personas_y_no_asignaciones(): void
    {
        $rol = Rol::where('nombre', 'Consulta')->first();
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => 'sede', 'ambito_id' => 1]);
        $usuario->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => 'sede', 'ambito_id' => 2]);

        $this->getJson("/api/seguridad/roles/{$rol->id}")->assertOk()->assertJsonPath('data.usuarios_count', 1);
        $this->assertSame(1, collect($this->getJson('/api/seguridad/roles')->json('data'))->firstWhere('id', $rol->id)['usuarios_count']);
    }

    public function test_lista_el_catalogo_de_permisos(): void
    {
        $this->getJson('/api/seguridad/permisos')->assertOk()->assertJsonCount(16, 'data');
    }

    public function test_crea_un_rol_con_permisos_y_lo_audita(): void
    {
        $id = $this->postJson('/api/seguridad/roles', [
            'nombre' => 'Auditor', 'descripcion' => 'Revisa', 'permisos' => ['auditoria.ver', 'consultas.ver'],
        ])->assertCreated()->assertJsonPath('data.permisos', ['auditoria.ver', 'consultas.ver'])->json('data.id');

        $registro = Auditoria::where('evento', 'permisos_actualizados')->where('auditable_id', $id)->first();
        $this->assertSame(['auditoria.ver', 'consultas.ver'], $registro->valores_nuevos['permisos']);
        $this->assertFalse(Rol::find($id)->es_sistema);
    }

    public function test_modifica_los_permisos_de_un_rol_predefinido(): void
    {
        $consulta = Rol::where('nombre', 'Consulta')->first();

        $this->putJson("/api/seguridad/roles/{$consulta->id}", [
            'nombre' => 'Consulta', 'descripcion' => 'Solo lectura', 'permisos' => ['consultas.ver'],
        ])->assertOk()->assertJsonPath('data.permisos', ['consultas.ver']);

        $registro = Auditoria::where('evento', 'permisos_actualizados')->latest('id')->first();
        $this->assertSame(['auditoria.ver', 'consultas.ver'], $registro->valores_anteriores['permisos']);
    }

    public function test_protege_los_roles_predefinidos(): void
    {
        $consulta = Rol::where('nombre', 'Consulta')->first();
        $admin = Rol::where('nombre', 'Administrador del sistema')->first();

        $this->putJson("/api/seguridad/roles/{$consulta->id}", ['nombre' => 'Lectores', 'permisos' => []])
            ->assertJsonValidationErrors(['nombre']);
        $this->putJson("/api/seguridad/roles/{$admin->id}", ['nombre' => $admin->nombre, 'permisos' => ['consultas.ver']])
            ->assertJsonValidationErrors(['permisos']);
        $this->deleteJson("/api/seguridad/roles/{$consulta->id}")->assertJsonValidationErrors(['rol']);
    }

    public function test_elimina_un_rol_propio_solo_si_no_esta_asignado(): void
    {
        $rol = Rol::create(['nombre' => 'Temporal']);
        $usuario = Usuario::factory()->create();
        $asignacion = $usuario->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => 'institucion']);

        $this->deleteJson("/api/seguridad/roles/{$rol->id}")->assertJsonValidationErrors(['rol']);

        $asignacion->delete();
        $this->deleteJson("/api/seguridad/roles/{$rol->id}")->assertNoContent();
        $this->assertNull(Rol::find($rol->id));
    }

    public function test_valida_nombre_unico_y_permisos_existentes(): void
    {
        $this->postJson('/api/seguridad/roles', ['nombre' => 'Consulta', 'permisos' => ['no.existe']])
            ->assertJsonValidationErrors(['nombre', 'permisos.0']);
    }

    public function test_un_tecnico_no_gestiona_roles(): void
    {
        $tecnico = Usuario::factory()->create();
        $tecnico->asignacionesRol()->create(['rol_id' => Rol::where('nombre', 'Encargado de red')->value('id'), 'ambito_tipo' => 'institucion']);

        $this->actingAs($tecnico)->getJson('/api/seguridad/roles')->assertForbidden();
        $this->actingAs($tecnico)->postJson('/api/seguridad/roles', ['nombre' => 'X', 'permisos' => []])->assertForbidden();
    }
}
