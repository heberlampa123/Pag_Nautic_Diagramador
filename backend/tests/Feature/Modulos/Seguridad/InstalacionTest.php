<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class InstalacionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_crea_una_cuenta_por_rol_con_contrasena_aleatoria_que_se_debe_cambiar(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEqualsCanonicalizing(Rol::pluck('nombre')->all(), Usuario::with('asignacionesRol.rol')->get()->map(fn ($u) => $u->asignacionesRol->sole()->rol->nombre)->all());
        foreach (Usuario::all() as $cuenta) {
            $this->assertTrue($cuenta->debe_cambiar_password);
            $this->assertFalse(Hash::check('Admin12345', $cuenta->password) || Hash::check('Prueba123', $cuenta->password));
        }
    }

    public function test_repetir_los_datos_iniciales_no_cambia_las_cuentas(): void
    {
        $this->seed(DatabaseSeeder::class);
        $antes = Usuario::orderBy('id')->pluck('password', 'usuario')->all();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($antes, Usuario::orderBy('id')->pluck('password', 'usuario')->all());
    }

    public function test_el_pasante_solo_consulta(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sede = Sede::create(['codigo' => 'CE', 'nombre' => 'Central']);
        $pasante = Usuario::where('usuario', 'pasante')->sole();
        $pasante->forceFill(['debe_cambiar_password' => false])->save();
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($pasante);

        $this->getJson('/api/auth/usuario')->assertJsonPath('data.permisos', ['consultas.ver']);
        foreach (['inicio', 'dispositivos', 'infraestructura/sedes', 'reportes/inventario'] as $ruta) {
            $this->getJson("/api/{$ruta}")->assertOk();
        }
        foreach (['auditoria', 'seguridad/usuarios', 'seguridad/roles'] as $ruta) {
            $this->getJson("/api/{$ruta}")->assertForbidden();
        }
        $this->postJson('/api/infraestructura/sedes', ['codigo' => 'XX', 'nombre' => 'Otra'])->assertForbidden();
        $this->putJson("/api/infraestructura/sedes/{$sede->id}", ['codigo' => 'XX', 'nombre' => 'Otra'])->assertForbidden();
        $this->postJson('/api/dispositivos', [])->assertForbidden();
        $this->putJson('/api/conexiones/color', [])->assertForbidden();
    }

    public function test_la_ip_del_usuario_solo_se_toma_de_un_proxy_de_confianza(): void
    {
        Route::get('/prueba-ip', fn () => request()->ip().' '.request()->getScheme());
        $cabeceras = ['X-Forwarded-For' => '10.1.2.3', 'X-Forwarded-Proto' => 'https'];

        TrustProxies::at([]);
        $this->get('/prueba-ip', $cabeceras)->assertContent('127.0.0.1 http');

        TrustProxies::at(['127.0.0.1']);
        $this->get('/prueba-ip', $cabeceras)->assertContent('10.1.2.3 https');
    }
}
