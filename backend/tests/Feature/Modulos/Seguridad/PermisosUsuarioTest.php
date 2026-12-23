<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermisosUsuarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermisosSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    private function asignar(Usuario $usuario, string $rol, string $ambito = 'institucion', ?int $id = null): void
    {
        $usuario->asignacionesRol()->create([
            'rol_id' => $this->rolId($rol),
            'ambito_tipo' => $ambito,
            'ambito_id' => $id,
        ]);
    }

    private function excepcional(Usuario $usuario, string $codigo, array $datos = []): void
    {
        PermisoExcepcional::forceCreate([
            'usuario_id' => $usuario->id,
            'permiso_id' => Permiso::where('codigo', $codigo)->value('id'),
            'ambito_tipo' => 'institucion',
            'inicia_en' => now()->subDay(),
            'finaliza_en' => now()->addDays(5),
            'motivo' => 'Apoyo temporal',
            'otorgado_por' => Usuario::factory()->create()->id,
            ...$datos,
        ]);
    }

    private function permisos(Usuario $usuario): array
    {
        return $this->actingAs($usuario)->getJson('/api/auth/usuario')->assertOk()->json('data.permisos');
    }

    public function test_el_administrador_tiene_todos_los_permisos(): void
    {
        $usuario = Usuario::factory()->create();
        $this->asignar($usuario, 'Administrador del sistema');

        $this->assertCount(count(PermisosSeeder::PERMISOS), $this->permisos($usuario));
    }

    public function test_devuelve_los_permisos_del_rol_y_sus_asignaciones(): void
    {
        $usuario = Usuario::factory()->create();
        $this->asignar($usuario, self::OPERADOR, 'edificio', 7);

        $this->actingAs($usuario)->getJson('/api/auth/usuario')
            ->assertJsonPath('data.permisos', ['consultas.institucion', 'consultas.ver', 'dispositivos.operar'])
            ->assertJsonPath('data.roles', [['rol' => self::OPERADOR, 'ambito_tipo' => 'edificio', 'ambito_id' => 7]]);
    }

    public function test_varios_roles_se_unen_sin_repetir(): void
    {
        $usuario = Usuario::factory()->create();
        $this->asignar($usuario, self::OPERADOR, 'edificio', 1);
        $this->asignar($usuario, 'Consulta');

        $this->assertSame(['auditoria.ver', 'consultas.institucion', 'consultas.ver', 'dispositivos.operar'], $this->permisos($usuario));
    }

    public function test_usuario_sin_roles_no_tiene_permisos(): void
    {
        $this->assertSame([], $this->permisos(Usuario::factory()->create()));
    }

    public function test_suma_solo_los_permisos_excepcionales_vigentes(): void
    {
        $usuario = Usuario::factory()->create();
        $this->asignar($usuario, 'Consulta');
        $this->excepcional($usuario, 'dispositivos.gestionar');
        $this->excepcional($usuario, 'planos.gestionar', ['inicia_en' => now()->subDays(10), 'finaliza_en' => now()->subDay()]);
        $this->excepcional($usuario, 'conexiones.gestionar', ['inicia_en' => now()->addDay(), 'finaliza_en' => now()->addDays(3)]);
        $this->excepcional($usuario, 'importacion.ejecutar', ['revocado_en' => now()]);

        $this->assertSame(['auditoria.ver', 'consultas.ver', 'dispositivos.gestionar'], $this->permisos($usuario));
    }

    public function test_el_inicio_de_sesion_devuelve_los_permisos(): void
    {
        $usuario = Usuario::factory()->create(['usuario' => 'tecnico']);
        $this->asignar($usuario, self::OPERADOR, 'piso', 3);

        $this->postJson('/api/auth/iniciar-sesion', ['usuario' => 'tecnico', 'password' => 'Clave12345'])
            ->assertOk()
            ->assertJsonPath('data.permisos', ['consultas.institucion', 'consultas.ver', 'dispositivos.operar']);
    }
}
