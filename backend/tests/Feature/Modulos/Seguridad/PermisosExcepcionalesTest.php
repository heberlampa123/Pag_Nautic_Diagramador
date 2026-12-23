<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermisosExcepcionalesTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/seguridad/permisos-excepcionales';

    private Usuario $admin;

    private Usuario $tecnico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermisosSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->admin = $this->conRol('Administrador del sistema');
        $this->tecnico = $this->conRol(self::OPERADOR);
        $this->actingAs($this->admin);
    }

    private function conRol(string $rol): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $this->rolId($rol), 'ambito_tipo' => 'institucion']);

        return $usuario;
    }

    private function datos(array $cambios = []): array
    {
        return [
            'usuario_id' => $this->tecnico->id,
            'permiso' => 'dispositivos.gestionar',
            'ambito_tipo' => 'institucion',
            'inicia_en' => now()->toIso8601String(),
            'finaliza_en' => now()->addDays(7)->toIso8601String(),
            'motivo' => 'Cubre vacaciones del técnico de redes',
            ...$cambios,
        ];
    }

    private function permisosDe(Usuario $usuario): array
    {
        return $this->actingAs($usuario)->getJson('/api/auth/usuario')->json('data.permisos');
    }

    public function test_otorga_un_permiso_que_se_aplica_de_inmediato(): void
    {
        $this->postJson(self::URL, $this->datos())
            ->assertCreated()
            ->assertJsonPath('data.estado', 'vigente')
            ->assertJsonPath('data.otorgado_por', $this->admin->nombre);

        $this->assertContains('dispositivos.gestionar', $this->permisosDe($this->tecnico));
        $this->assertSame('creado', Auditoria::where('auditable_tipo', 'permiso_excepcional')->value('evento'));
    }

    public function test_no_dura_mas_de_30_dias(): void
    {
        $this->postJson(self::URL, $this->datos(['finaliza_en' => now()->addDays(31)->toIso8601String()]))
            ->assertJsonValidationErrors(['finaliza_en']);
        $this->postJson(self::URL, $this->datos(['finaliza_en' => now()->addDays(30)->toIso8601String()]))->assertCreated();
    }

    public function test_valida_fechas_y_motivo(): void
    {
        $this->postJson(self::URL, $this->datos([
            'inicia_en' => now()->subDay()->toIso8601String(),
            'motivo' => 'corto',
        ]))->assertJsonValidationErrors(['inicia_en', 'motivo']);

        $this->postJson(self::URL, $this->datos(['finaliza_en' => now()->subHour()->toIso8601String()]))
            ->assertJsonValidationErrors(['finaliza_en']);
    }

    public function test_no_puede_otorgarse_a_si_mismo(): void
    {
        $this->postJson(self::URL, $this->datos(['usuario_id' => $this->admin->id]))
            ->assertJsonPath('errors.usuario_id.0', 'No puede otorgarse permisos excepcionales a sí mismo.');
    }

    public function test_no_se_otorga_a_un_usuario_desactivado(): void
    {
        $this->tecnico->update(['activo' => false]);

        $this->postJson(self::URL, $this->datos())->assertJsonValidationErrors(['usuario_id']);
    }

    public function test_solo_un_administrador_los_otorga_y_consulta(): void
    {
        $otro = $this->conRol('Consulta');

        $this->actingAs($this->tecnico)->postJson(self::URL, $this->datos(['usuario_id' => $otro->id]))->assertForbidden();
        $this->actingAs($this->tecnico)->getJson(self::URL)->assertForbidden();
    }

    public function test_no_se_superponen_y_se_renueva_a_continuacion(): void
    {
        $fin = now()->addDays(7);
        $this->postJson(self::URL, $this->datos(['finaliza_en' => $fin->toIso8601String()]))->assertCreated();

        $this->postJson(self::URL, $this->datos(['inicia_en' => now()->addDays(3)->toIso8601String()]))
            ->assertJsonValidationErrors(['inicia_en']);

        // Renovación: empieza cuando termina el actual, con un nuevo motivo.
        $this->postJson(self::URL, $this->datos([
            'inicia_en' => $fin->toIso8601String(),
            'finaliza_en' => $fin->copy()->addDays(20)->toIso8601String(),
            'motivo' => 'Se extienden las vacaciones del titular',
        ]))->assertCreated()->assertJsonPath('data.estado', 'programado');
    }

    public function test_vence_solo_y_se_registra_en_la_auditoria(): void
    {
        $id = $this->postJson(self::URL, $this->datos(['finaliza_en' => now()->addDay()->toIso8601String()]))->json('data.id');

        $this->travel(2)->days();

        $this->assertNotContains('dispositivos.gestionar', $this->permisosDe($this->tecnico));
        $this->artisan('seguridad:registrar-vencidos')->assertSuccessful();
        $this->artisan('seguridad:registrar-vencidos')->assertSuccessful();
        $this->assertSame(1, Auditoria::where('evento', 'permiso_vencido')->where('auditable_id', $id)->count());
        $this->actingAs($this->admin)->getJson(self::URL.'?estado=vencido')->assertJsonCount(1, 'data');
    }

    public function test_la_revocacion_tiene_efecto_inmediato(): void
    {
        $id = $this->postJson(self::URL, $this->datos())->json('data.id');

        $this->postJson(self::URL."/{$id}/revocar", ['motivo_revocacion' => 'corto'])->assertJsonValidationErrors(['motivo_revocacion']);
        $this->postJson(self::URL."/{$id}/revocar", ['motivo_revocacion' => 'El titular volvió antes'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'revocado')
            ->assertJsonPath('data.revocado_por', $this->admin->nombre);

        $this->assertNotContains('dispositivos.gestionar', $this->permisosDe($this->tecnico));
        $this->actingAs($this->admin)->postJson(self::URL."/{$id}/revocar", ['motivo_revocacion' => 'Otra vez lo mismo'])
            ->assertJsonValidationErrors(['motivo_revocacion']);
        $this->assertNotNull(PermisoExcepcional::find($id)->revocado_en);
    }

    public function test_filtra_por_estado_y_usuario(): void
    {
        $this->postJson(self::URL, $this->datos())->assertCreated();
        $this->postJson(self::URL, $this->datos([
            'permiso' => 'planos.gestionar',
            'inicia_en' => now()->addDays(2)->toIso8601String(),
            'finaliza_en' => now()->addDays(5)->toIso8601String(),
        ]))->assertCreated();

        $this->getJson(self::URL.'?estado=vigente')->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'?estado=programado')->assertJsonCount(1, 'data');
        $this->getJson(self::URL."?usuario_id={$this->tecnico->id}")->assertJsonCount(2, 'data');
        $this->getJson(self::URL."?usuario_id={$this->admin->id}")->assertJsonCount(0, 'data');
    }

    public function test_busca_por_usuario_o_permiso_y_muestra_uno(): void
    {
        $this->tecnico->update(['nombre' => 'Rosa Quispe', 'usuario' => 'rquispe']);
        $permiso = $this->postJson(self::URL, $this->datos())->json('data');

        $this->getJson(self::URL.'?buscar=quispe')->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'?buscar='.urlencode(mb_substr($permiso['permiso']['nombre'], 0, 8)))->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'?buscar=nadie')->assertJsonCount(0, 'data');
        $this->getJson(self::URL."/{$permiso['id']}")->assertOk()->assertJsonPath('data.usuario.nombre', 'Rosa Quispe');
        $this->actingAs($this->tecnico)->getJson(self::URL."/{$permiso['id']}")->assertForbidden();
    }
}
