<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Servicios\PasswordTemporal;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GestionUsuariosTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermisosSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->admin = $this->conRol(Usuario::factory()->create(['nombre' => 'Admin']), 'Administrador del sistema');
    }

    private function conRol(Usuario $usuario, string $rol, string $ambito = 'institucion', ?int $id = null): Usuario
    {
        $usuario->asignacionesRol()->create(['rol_id' => $this->rol($rol), 'ambito_tipo' => $ambito, 'ambito_id' => $id]);

        return $usuario;
    }

    private function rol(string $nombre): int
    {
        return Rol::where('nombre', $nombre)->value('id');
    }

    public function test_solo_el_administrador_gestiona_usuarios(): void
    {
        $tecnico = $this->conRol(Usuario::factory()->create(), 'Encargado de red');

        $this->actingAs($tecnico)->getJson('/api/seguridad/usuarios')->assertForbidden();
        $this->actingAs($tecnico)->postJson('/api/seguridad/usuarios', [])->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/seguridad/usuarios')->assertOk();
    }

    public function test_lista_busca_y_filtra_por_estado(): void
    {
        Usuario::factory()->create(['nombre' => 'Juan Pérez', 'usuario' => 'jperez']);
        Usuario::factory()->inactivo()->create(['nombre' => 'Ana Rojas', 'usuario' => 'arojas']);
        $this->actingAs($this->admin);

        $this->getJson('/api/seguridad/usuarios?buscar=PEREZ')->assertJsonCount(1, 'data')->assertJsonPath('data.0.usuario', 'jperez');
        $this->getJson('/api/seguridad/usuarios?estado=inactivos')->assertJsonCount(1, 'data')->assertJsonPath('data.0.usuario', 'arojas');
        $this->getJson('/api/seguridad/usuarios')->assertJsonCount(3, 'data')->assertJsonStructure(['meta' => ['total', 'last_page']]);
        $this->getJson('/api/seguridad/usuarios?rol_id='.$this->rol('Administrador del sistema'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.nombre', 'Admin');
    }

    public function test_crea_un_usuario_que_debe_cambiar_su_contrasena(): void
    {
        $temporal = $this->actingAs($this->admin)->postJson('/api/seguridad/usuarios', [
            'nombre' => 'Juan Pérez', 'usuario' => ' JPerez ', 'correo' => 'JUAN@upea.bo',
        ])->assertCreated()->assertJsonPath('data.usuario', 'jperez')->assertJsonPath('data.debe_cambiar_password', true)
            ->assertHeader('Cache-Control', 'no-store, private')->json('password_temporal');

        $usuario = Usuario::where('usuario', 'jperez')->first();
        $this->assertSame('juan@upea.bo', $usuario->correo);
        $this->assertTrue(Hash::check($temporal, $usuario->password));
        // Solo se ve esa vez: ni en la ficha ni en la auditoría.
        $this->getJson("/api/seguridad/usuarios/{$usuario->id}")->assertOk()->assertJsonMissingPath('password_temporal');
        $this->assertFalse(DB::table('auditorias')->whereRaw('valores_nuevos::text like ?', ["%{$temporal}%"])->exists());
    }

    public function test_la_contrasena_temporal_es_distinta_cada_vez_y_facil_de_dictar(): void
    {
        $generadas = array_map(fn () => PasswordTemporal::generar(), range(1, 200));

        $this->assertCount(200, array_unique($generadas));
        foreach ($generadas as $p) {
            $this->assertMatchesRegularExpression('/^([a-hjkmnp-z2-9]{4}-){2}[a-hjkmnp-z2-9]{4}$/', $p);
            // Cumple lo que se pide a cualquier contraseña: letras y números.
            $this->assertTrue(preg_match('/[a-z]/', $p) && preg_match('/\d/', $p));
        }
    }

    public function test_valida_el_alta_de_usuario(): void
    {
        Usuario::factory()->create(['usuario' => 'jperez', 'correo' => 'j@upea.bo']);

        $this->actingAs($this->admin)->postJson('/api/seguridad/usuarios', [
            'nombre' => '', 'usuario' => 'jperez', 'correo' => 'j@upea.bo', 'password' => 'Escrita123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['nombre', 'usuario', 'correo', 'password']);

        $this->postJson('/api/seguridad/usuarios', ['nombre' => 'X', 'usuario' => 'con espacio'])
            ->assertJsonValidationErrors(['usuario']);
    }

    public function test_edita_un_usuario_sin_tocar_la_contrasena(): void
    {
        $usuario = Usuario::factory()->create(['usuario' => 'jperez']);

        $this->actingAs($this->admin)->putJson("/api/seguridad/usuarios/{$usuario->id}", [
            'nombre' => 'Juan P.', 'usuario' => 'jperez', 'correo' => null,
        ])->assertOk()->assertJsonPath('data.nombre', 'Juan P.');

        $this->putJson("/api/seguridad/usuarios/{$usuario->id}", ['nombre' => 'X', 'usuario' => 'jperez', 'password' => 'Nueva1234'])
            ->assertJsonValidationErrors(['password']);
    }

    public function test_desactiva_y_reactiva_un_usuario(): void
    {
        $usuario = Usuario::factory()->create();
        $this->actingAs($this->admin);

        $this->postJson("/api/seguridad/usuarios/{$usuario->id}/desactivar")->assertOk()->assertJsonPath('data.activo', false);
        $this->postJson("/api/seguridad/usuarios/{$usuario->id}/activar")->assertOk()->assertJsonPath('data.activo', true);
    }

    public function test_no_puede_desactivarse_a_si_mismo(): void
    {
        $otroAdmin = $this->conRol(Usuario::factory()->create(), 'Administrador del sistema');

        $this->actingAs($this->admin)->postJson("/api/seguridad/usuarios/{$this->admin->id}/desactivar")
            ->assertUnprocessable()->assertJsonPath('errors.activo.0', 'No puede desactivar su propia cuenta.');
        $this->assertTrue($otroAdmin->fresh()->activo);
    }

    public function test_no_se_puede_desactivar_al_ultimo_administrador(): void
    {
        // Un segundo administrador desactivado no cuenta (RN-15).
        $this->conRol(Usuario::factory()->inactivo()->create(), 'Administrador del sistema');
        $gestor = Rol::create(['nombre' => 'Gestor de cuentas']);
        $gestor->permisos()->attach(DB::table('permisos')->where('codigo', 'seguridad.gestionar')->value('id'));
        $actor = $this->conRol(Usuario::factory()->create(), 'Gestor de cuentas');

        $this->actingAs($actor)->postJson("/api/seguridad/usuarios/{$this->admin->id}/desactivar")
            ->assertUnprocessable()->assertJsonPath('errors.activo.0', 'No se puede desactivar al último administrador activo.');
        $this->assertTrue($this->admin->fresh()->activo);
    }

    public function test_restablece_la_contrasena_y_desbloquea(): void
    {
        $usuario = Usuario::factory()->create(['intentos_fallidos' => 3, 'bloqueado_hasta' => now()->addMinutes(10)]);

        $temporal = $this->actingAs($this->admin)->postJson("/api/seguridad/usuarios/{$usuario->id}/restablecer-password")
            ->assertOk()->assertJsonPath('data.bloqueado', false)->json('password_temporal');

        $usuario->refresh();
        $this->assertTrue(Hash::check($temporal, $usuario->password));
        $this->assertTrue($usuario->debe_cambiar_password);
        $this->assertNull($usuario->bloqueado_hasta);
        $this->assertSame(0, $usuario->intentos_fallidos);
    }

    public function test_no_restablece_su_propia_contrasena(): void
    {
        $antes = $this->admin->password;

        $this->actingAs($this->admin)->postJson("/api/seguridad/usuarios/{$this->admin->id}/restablecer-password")->assertJsonValidationErrors('password');

        $this->assertSame($antes, $this->admin->fresh()->password);
    }

    public function test_asigna_y_quita_roles_por_ambito(): void
    {
        $usuario = Usuario::factory()->create();
        $sede = DB::table('sedes')->insertGetId(['nombre' => 'Central', 'codigo' => 'C']);
        $this->actingAs($this->admin);

        $id = $this->postJson("/api/seguridad/usuarios/{$usuario->id}/asignaciones", [
            'rol_id' => $this->rol('Encargado de red'), 'ambito_tipo' => 'sede', 'ambito_id' => $sede,
        ])->assertCreated()->assertJsonPath('data.ambito_nombre', 'Central')->json('data.id');

        $this->postJson("/api/seguridad/usuarios/{$usuario->id}/asignaciones", [
            'rol_id' => $this->rol('Encargado de red'), 'ambito_tipo' => 'sede', 'ambito_id' => $sede,
        ])->assertJsonValidationErrors(['rol_id']);

        $this->deleteJson("/api/seguridad/usuarios/{$usuario->id}/asignaciones/{$id}")->assertNoContent();
        $this->assertSame(0, $usuario->asignacionesRol()->count());
    }

    public function test_valida_el_ambito_de_la_asignacion(): void
    {
        $usuario = Usuario::factory()->create();
        $url = "/api/seguridad/usuarios/{$usuario->id}/asignaciones";
        $rol = $this->rol('Consulta');
        $this->actingAs($this->admin);

        $this->postJson($url, ['rol_id' => $rol, 'ambito_tipo' => 'edificio'])->assertJsonValidationErrors(['ambito_id']);
        $this->postJson($url, ['rol_id' => $rol, 'ambito_tipo' => 'edificio', 'ambito_id' => 999])->assertJsonValidationErrors(['ambito_id']);
        $this->postJson($url, ['rol_id' => $rol, 'ambito_tipo' => 'institucion', 'ambito_id' => 1])->assertJsonValidationErrors(['ambito_id']);
        $this->postJson($url, ['rol_id' => $rol, 'ambito_tipo' => 'institucion'])->assertCreated();
    }

    public function test_no_se_quita_el_rol_al_ultimo_administrador(): void
    {
        $asignacion = $this->admin->asignacionesRol()->first();

        $this->actingAs($this->admin)->deleteJson("/api/seguridad/usuarios/{$this->admin->id}/asignaciones/{$asignacion->id}")
            ->assertJsonValidationErrors(['rol_id']);

        $this->conRol(Usuario::factory()->create(), 'Administrador del sistema');
        $this->deleteJson("/api/seguridad/usuarios/{$this->admin->id}/asignaciones/{$asignacion->id}")->assertNoContent();
    }

    public function test_no_quita_asignaciones_de_otro_usuario(): void
    {
        $otro = $this->conRol(Usuario::factory()->create(), 'Consulta');
        $usuario = Usuario::factory()->create();

        $this->actingAs($this->admin)
            ->deleteJson("/api/seguridad/usuarios/{$usuario->id}/asignaciones/{$otro->asignacionesRol()->first()->id}")
            ->assertNotFound();
    }

    public function test_no_existe_la_eliminacion_de_usuarios(): void
    {
        $usuario = Usuario::factory()->create();

        $this->actingAs($this->admin)->deleteJson("/api/seguridad/usuarios/{$usuario->id}")->assertMethodNotAllowed();
    }
}
