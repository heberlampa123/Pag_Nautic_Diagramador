<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Seguridad\Middleware\ExigirCambioPassword;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Como la SPA: Sanctum solo usa la sesión para peticiones de un dominio "stateful".
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    private function iniciar(string $usuario, string $password = 'Clave12345')
    {
        return $this->postJson('/api/auth/iniciar-sesion', compact('usuario', 'password'));
    }

    public function test_inicia_sesion_con_credenciales_validas(): void
    {
        $usuario = Usuario::factory()->create(['usuario' => 'jperez', 'intentos_fallidos' => 3]);

        $this->iniciar('jperez')
            ->assertOk()
            ->assertJsonPath('data.usuario', 'jperez')
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($usuario, 'web');
        $usuario->refresh();
        $this->assertSame(0, $usuario->intentos_fallidos);
        $this->assertNotNull($usuario->ultimo_acceso);
    }

    public function test_credenciales_invalidas_muestran_mensaje_generico(): void
    {
        Usuario::factory()->create(['usuario' => 'jperez']);

        $mala = $this->iniciar('jperez', 'otra-clave')->assertUnprocessable();
        $inexistente = $this->iniciar('nadie')->assertUnprocessable();

        $this->assertSame('Usuario o contraseña incorrectos.', $mala->json('errors.usuario.0'));
        $this->assertSame($mala->json('errors'), $inexistente->json('errors'));
        $this->assertGuest('web');
    }

    public function test_valida_campos_obligatorios(): void
    {
        $this->postJson('/api/auth/iniciar-sesion', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['usuario', 'password']);
    }

    public function test_usuario_desactivado_no_puede_iniciar_sesion(): void
    {
        Usuario::factory()->inactivo()->create(['usuario' => 'jperez']);

        $this->iniciar('jperez')
            ->assertUnprocessable()
            ->assertJsonPath('errors.usuario.0', 'Usuario o contraseña incorrectos.');
        $this->assertGuest('web');
    }

    public function test_bloquea_la_cuenta_15_minutos_tras_5_intentos_fallidos(): void
    {
        $usuario = Usuario::factory()->create(['usuario' => 'jperez']);

        for ($i = 0; $i < 4; $i++) {
            $this->iniciar('jperez', 'mala')->assertUnprocessable();
        }
        $this->assertSame(4, $usuario->refresh()->intentos_fallidos);

        $this->iniciar('jperez', 'mala')->assertStatus(423);
        $this->assertTrue($usuario->refresh()->bloqueado_hasta->isFuture());

        // Bloqueada: ni la contraseña correcta permite entrar.
        $this->iniciar('jperez')->assertStatus(423)->assertJsonPath('errors.usuario.0', fn ($m) => str_contains($m, '15 minuto'));
        $this->assertGuest('web');

        $this->travel(16)->minutes();
        $this->iniciar('jperez')->assertOk();
        $this->assertNull($usuario->refresh()->bloqueado_hasta);
    }

    public function test_devuelve_el_usuario_actual(): void
    {
        $usuario = Usuario::factory()->create();

        $this->actingAs($usuario)->getJson('/api/auth/usuario')
            ->assertOk()
            ->assertJsonPath('data.id', $usuario->id);
    }

    public function test_rutas_protegidas_exigen_sesion(): void
    {
        $this->getJson('/api/auth/usuario')->assertUnauthorized();
        $this->postJson('/api/auth/cerrar-sesion')->assertUnauthorized();
    }

    public function test_cierra_sesion(): void
    {
        Usuario::factory()->create(['usuario' => 'jperez']);
        $this->iniciar('jperez')->assertOk();

        $this->postJson('/api/auth/cerrar-sesion')->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_usuario_desactivado_pierde_la_sesion_abierta(): void
    {
        $usuario = Usuario::factory()->create();
        $this->actingAs($usuario);
        $usuario->update(['activo' => false]);

        $this->getJson('/api/auth/usuario')->assertUnauthorized();
        $this->assertGuest('web');
    }

    public function test_cambia_la_contrasena_propia(): void
    {
        $usuario = Usuario::factory()->debeCambiarPassword()->create();

        $this->actingAs($usuario)->putJson('/api/auth/password', [
            'password_actual' => 'Clave12345',
            'password' => 'NuevaClave1',
            'password_confirmation' => 'NuevaClave1',
        ])->assertOk()->assertJsonPath('data.debe_cambiar_password', false);

        $this->assertTrue(Hash::check('NuevaClave1', $usuario->refresh()->password));
    }

    public function test_cambio_de_contrasena_exige_la_actual_y_una_clave_robusta(): void
    {
        $usuario = Usuario::factory()->create();

        $this->actingAs($usuario)->putJson('/api/auth/password', [
            'password_actual' => 'incorrecta',
            'password' => 'solotexto',
            'password_confirmation' => 'solotexto',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password_actual', 'password']);
    }

    public function test_si_debe_cambiar_la_contrasena_no_accede_a_otras_rutas(): void
    {
        $usuario = Usuario::factory()->debeCambiarPassword()->create();
        $this->app['router']->middleware(['auth:sanctum', ExigirCambioPassword::class])
            ->get('/api/prueba-protegida', fn () => 'ok');

        $this->actingAs($usuario)->getJson('/api/prueba-protegida')->assertForbidden();
        $this->actingAs($usuario)->getJson('/api/auth/usuario')->assertOk();
    }
}
