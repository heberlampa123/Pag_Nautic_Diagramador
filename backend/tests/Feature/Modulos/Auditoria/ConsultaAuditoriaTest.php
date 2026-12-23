<?php

namespace Tests\Feature\Modulos\Auditoria;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Auditoria\Servicios\CatalogoAuditoria;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class ConsultaAuditoriaTest extends TestCase
{
    use ConInventario, RefreshDatabase;

    private const URL = '/api/auditoria';

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    private function equipo(Ambiente $ambiente, string $nombre): Dispositivo
    {
        static $n = 0;

        return $this->registrarEn($ambiente, $this->modeloDe('Switch', 'Cisco', 'C'.++$n), ['nombre' => $nombre]);
    }

    public function test_muestra_el_cambio_con_nombres_en_lugar_de_numeros(): void
    {
        $autor = $this->administradorInventario = auth()->user();
        $origen = $this->ambiente('Oficina 1', 1);
        $sw = $this->equipo($origen, 'SW1');
        $destino = $this->ambiente('Oficina 2', 2);
        $sw->forceFill(['ambiente_id' => $destino->id, 'estado' => 'averiado', 'garantia_hasta' => '2028-01-10'])->save();

        $fila = $this->getJson(self::URL.'?evento=actualizado&buscar=SW1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.accion', 'Modificó')
            ->assertJsonPath('data.0.elemento', 'SW1')
            ->assertJsonPath('data.0.dispositivo_id', $sw->id)
            ->assertJsonPath('data.0.usuario', $autor->nombre)
            ->json('data.0');
        $cambios = collect($this->getJson(self::URL."/{$fila['id']}")->assertOk()->assertJsonPath('data.origen.ip', '127.0.0.1')->json('data.cambios'))->keyBy('campo');

        $this->assertSame(['Oficina 1 · Piso 1 · Edificio B', 'Oficina 2 · Piso 2 · Edificio B'], [$cambios['Ambiente']['antes'], $cambios['Ambiente']['despues']]);
        $this->assertSame(['En uso', 'Averiado'], [$cambios['Estado']['antes'], $cambios['Estado']['despues']]);
        $this->assertSame([null, '10/01/2028'], [$cambios['Garantía hasta']['antes'], $cambios['Garantía hasta']['despues']]);
    }

    public function test_filtra_por_usuario_modulo_y_fechas(): void
    {
        $this->travelTo('2026-12-11 03:30:00');
        $oficina = $this->ambiente('Oficina 1', 1);
        $this->travelTo('2026-12-15 12:00:00');
        $otro = $this->conRol('Administrador del sistema');
        $this->actingAs($otro);
        $oficina->update(['nombre' => 'Laboratorio']);

        $this->getJson(self::URL."?usuario_id={$otro->id}")->assertJsonPath('data.*.resumen', ['Nombre: Oficina 1 → Laboratorio']);
        // 23:30 del 10 en Bolivia.
        $this->getJson(self::URL.'?modulo=infraestructura&desde=2026-12-10&hasta=2026-12-10&buscar=Oficina')->assertJsonPath('data.*.accion', ['Creó']);
        $this->getJson(self::URL.'?modulo=otro')->assertJsonValidationErrors('modulo');
        $this->getJson(self::URL.'/opciones')->assertOk()->assertJsonFragment(['id' => $otro->id, 'nombre' => $otro->nombre]);
    }

    public function test_conserva_el_nombre_de_lo_eliminado_y_lee_los_tipos_antiguos(): void
    {
        $sw = $this->equipo($this->ambiente('Oficina 1', 1), 'SW1');
        $archivo = $sw->adjuntos()->forceCreate(['ruta' => 'x.pdf', 'nombre_original' => 'acta.pdf', 'tipo_mime' => 'application/pdf', 'tamano_bytes' => 10]);
        $archivo->delete();
        DB::table('auditorias')->insert(['evento' => 'eliminado', 'auditable_tipo' => RedVlan::class, 'auditable_id' => 999, 'created_at' => now(), 'valores_anteriores' => json_encode(['dispositivo_id' => $sw->id])]);

        $this->getJson(self::URL.'?evento=eliminado&buscar=SW1')->assertJsonPath('data.*.elemento', ['SW1', 'acta.pdf'])
            ->assertJsonPath('data.0.tipo', 'Red de VLAN');
        $this->getJson(self::URL.'?evento=eliminado&modulo=red')->assertJsonCount(1, 'data');
    }

    public function test_sabe_buscar_el_nombre_de_todos_los_tipos(): void
    {
        foreach (CatalogoAuditoria::TIPOS as $tipo => [, , $consulta]) {
            $this->assertEmpty(DB::select("select id, nombre from ({$consulta}) as x where id = 0"), $tipo);
        }
    }

    public function test_no_muestra_la_contrasena(): void
    {
        $cuenta = $this->conRol('Consulta');
        $cuenta->forceFill(['password' => 'Nueva-Clave-123'])->save();

        $this->getJson(self::URL.'?evento=actualizado&modulo=seguridad')->assertJsonPath('data.0.resumen', 'Contraseña: cambió');
    }

    public function test_consulta_solo_ve_su_ambito_sin_usuarios_ni_direccion_ip(): void
    {
        $mio = $this->ambiente('Oficina 1', 1);
        $this->equipo($mio, 'MIO');
        $this->equipo($this->ambiente('Oficina 2', 2), 'AJENO');
        $ajeno = Auditoria::where('auditable_tipo', 'dispositivo')->latest('id')->firstOrFail();
        $propio = Auditoria::where('auditable_tipo', 'dispositivo')->oldest('id')->firstOrFail();

        $this->actingAs($this->conRol('Consulta', 'ambiente', $mio->id));

        $tipos = collect($this->getJson(self::URL)->assertOk()->json('data'))->pluck('elemento', 'tipo');
        $this->assertSame('MIO', $tipos['Dispositivo']);
        $this->assertSame('Oficina 1 · Piso 1 · Edificio B', $tipos['Ambiente']);
        // Ni lo que está por encima de su ambiente, ni catálogos ni usuarios.
        $this->assertSame([], $tipos->keys()->diff(['Dispositivo', 'Ambiente', 'Puerto'])->values()->all());
        $this->getJson(self::URL."/{$propio->id}")->assertOk()->assertJsonPath('data.origen', null);
        $this->getJson(self::URL."/{$ajeno->id}")->assertNotFound();
        // Quien creó el ambiente y quien registró el equipo.
        $this->getJson(self::URL.'/opciones')->assertJsonCount(2, 'data.usuarios');
    }

    public function test_consulta_en_toda_la_institucion_no_ve_usuarios_ni_custodios(): void
    {
        $this->custodio();
        $this->actingAs($this->conRol('Consulta'));

        $this->getJson(self::URL.'?modulo=seguridad')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::URL.'?buscar=Ana Quispe')->assertJsonCount(0, 'data');
    }

    public function test_exporta_lo_filtrado_y_queda_registrado(): void
    {
        $this->equipo($this->ambiente('Oficina 1', 1), 'SW1');

        $csv = $this->get(self::URL.'/exportar?formato=csv&evento=creado&modulo=dispositivos')->assertOk()->streamedContent();

        $this->assertStringContainsString(';Creó;Dispositivo;SW1;', $csv);
        $this->getJson(self::URL.'?evento=exportacion')
            ->assertJsonPath('data.0.elemento', 'Auditoría')
            ->assertJsonPath('data.0.resumen', 'CSV, 1 filas');
    }

    public function test_separa_los_cambios_de_los_accesos_y_exportaciones(): void
    {
        $this->ambiente('Oficina 1', 1);
        $this->get(self::URL.'/exportar?formato=csv&grupo=cambios')->assertOk();
        DB::table('auditorias')->insert(['evento' => 'inicio_sesion', 'auditable_tipo' => 'usuario', 'auditable_id' => auth()->id(), 'usuario_id' => auth()->id(), 'created_at' => now()]);

        $eventos = fn (string $grupo) => collect($this->getJson(self::URL."?grupo={$grupo}")->assertOk()->json('data'))->pluck('evento')->unique()->sort()->values()->all();
        $this->assertSame(['exportacion', 'inicio_sesion'], $eventos('accesos'));
        $this->assertEmpty(array_intersect(['exportacion', 'inicio_sesion'], $eventos('cambios')));
        $this->assertContains('creado', $eventos('cambios'));
        $this->getJson(self::URL.'/opciones?grupo=accesos')->assertJsonPath('data.acciones.*.id', ['exportacion', 'inicio_sesion'])->assertJsonPath('data.ve_accesos', true);
        $this->getJson(self::URL.'?grupo=otro')->assertJsonValidationErrors('grupo');
    }

    public function test_exige_el_permiso_de_auditoria(): void
    {
        $this->actingAs($this->conRol('Encargado de red'));

        foreach (['', '/opciones', '/1', '/exportar?formato=csv'] as $ruta) {
            $this->getJson(self::URL.$ruta)->assertForbidden();
        }
    }
}
