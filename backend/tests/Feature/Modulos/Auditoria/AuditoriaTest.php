<?php

namespace Tests\Feature\Modulos\Auditoria;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    private function ultima(string $evento): Auditoria
    {
        return Auditoria::where('evento', $evento)->latest('id')->firstOrFail();
    }

    public function test_registra_la_creacion_con_usuario_ip_y_valores_nuevos(): void
    {
        $admin = Usuario::factory()->create();
        $this->actingAs($admin);

        $rol = Rol::create(['nombre' => 'Auditor', 'descripcion' => 'Revisa cambios']);

        $registro = $this->ultima('creado');
        $this->assertSame($admin->id, $registro->usuario_id);
        $this->assertSame('rol', $registro->auditable_tipo);
        $this->assertSame($rol->id, $registro->auditable_id);
        $this->assertNull($registro->valores_anteriores);
        $this->assertSame('Auditor', $registro->valores_nuevos['nombre']);
        $this->assertArrayNotHasKey('created_at', $registro->valores_nuevos);
        $this->assertSame('127.0.0.1', $registro->direccion_ip);
    }

    public function test_registra_solo_los_campos_modificados_con_valor_anterior_y_nuevo(): void
    {
        $rol = Rol::create(['nombre' => 'Auditor', 'descripcion' => 'Revisa cambios']);

        $rol->update(['descripcion' => 'Revisa la auditoría']);

        $registro = $this->ultima('actualizado');
        $this->assertSame(['descripcion' => 'Revisa cambios'], $registro->valores_anteriores);
        $this->assertSame(['descripcion' => 'Revisa la auditoría'], $registro->valores_nuevos);
        $this->assertTrue($rol->auditorias()->where('evento', 'actualizado')->exists());
    }

    public function test_no_registra_guardados_sin_cambios_ni_datos_tecnicos(): void
    {
        $usuario = Usuario::factory()->create();
        $antes = Auditoria::count();

        $usuario->save();
        $usuario->forceFill(['ultimo_acceso' => now(), 'intentos_fallidos' => 2])->save();

        $this->assertSame($antes, Auditoria::count());
    }

    public function test_la_contrasena_se_registra_oculta(): void
    {
        $usuario = Usuario::factory()->create();
        $this->assertSame('(oculto)', $usuario->auditorias()->first()->valores_nuevos['password']);

        $usuario->update(['password' => 'OtraClave1']);

        $registro = $this->ultima('actualizado');
        $this->assertSame(['password' => '(oculto)'], $registro->valores_anteriores);
        $this->assertSame(['password' => '(oculto)'], $registro->valores_nuevos);
    }

    public function test_registra_la_eliminacion_con_los_valores_anteriores(): void
    {
        $rol = Rol::create(['nombre' => 'Temporal']);
        $rol->delete();

        $registro = $this->ultima('eliminado');
        $this->assertSame('Temporal', $registro->valores_anteriores['nombre']);
        $this->assertNull($registro->valores_nuevos);
    }

    public function test_la_auditoria_no_puede_modificarse_ni_eliminarse(): void
    {
        Rol::create(['nombre' => 'Auditor']);
        $registro = $this->ultima('creado');

        try {
            $registro->update(['evento' => 'alterado']);
            $this->fail('Debió impedir la modificación.');
        } catch (LogicException) {
        }
        try {
            $registro->delete();
            $this->fail('Debió impedir la eliminación.');
        } catch (LogicException) {
        }

        // Aun saltando el modelo, la base de datos ignora UPDATE y DELETE.
        DB::table('auditorias')->where('id', $registro->id)->update(['evento' => 'alterado']);
        DB::table('auditorias')->where('id', $registro->id)->delete();
        $this->assertSame('creado', DB::table('auditorias')->where('id', $registro->id)->value('evento'));
    }

    public function test_registra_inicio_y_cierre_de_sesion(): void
    {
        $usuario = Usuario::factory()->create(['usuario' => 'jperez']);

        $this->postJson('/api/auth/iniciar-sesion', ['usuario' => 'jperez', 'password' => 'Clave12345'])->assertOk();
        $this->postJson('/api/auth/cerrar-sesion')->assertNoContent();

        $this->assertSame($usuario->id, $this->ultima('inicio_sesion')->usuario_id);
        $this->assertSame($usuario->id, $this->ultima('cierre_sesion')->usuario_id);
    }

    public function test_registra_intentos_fallidos_y_el_bloqueo(): void
    {
        $usuario = Usuario::factory()->create(['usuario' => 'jperez']);

        $this->postJson('/api/auth/iniciar-sesion', ['usuario' => 'nadie', 'password' => 'x']);
        $fallo = $this->ultima('inicio_fallido');
        $this->assertNull($fallo->usuario_id);
        $this->assertEquals(['usuario' => 'nadie', 'motivo' => 'credenciales_invalidas'], $fallo->valores_nuevos); // jsonb reordena las claves

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/iniciar-sesion', ['usuario' => 'jperez', 'password' => 'mala']);
        }
        $this->assertSame(5, Auditoria::where('evento', 'inicio_fallido')->where('usuario_id', $usuario->id)->count());
        $this->assertSame($usuario->id, $this->ultima('bloqueo_cuenta')->auditable_id);

        $this->postJson('/api/auth/iniciar-sesion', ['usuario' => 'jperez', 'password' => 'Clave12345'])->assertStatus(423);
        $this->assertSame('cuenta_bloqueada', $this->ultima('inicio_fallido')->valores_nuevos['motivo']);
    }

    public function test_registra_el_intento_de_un_usuario_desactivado(): void
    {
        Usuario::factory()->inactivo()->create(['usuario' => 'jperez']);

        $this->postJson('/api/auth/iniciar-sesion', ['usuario' => 'jperez', 'password' => 'Clave12345']);

        $this->assertSame('usuario_inactivo', $this->ultima('inicio_fallido')->valores_nuevos['motivo']);
    }
}
