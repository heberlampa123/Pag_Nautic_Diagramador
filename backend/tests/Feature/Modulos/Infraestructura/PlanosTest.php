<?php

namespace Tests\Feature\Modulos\Infraestructura;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class PlanosTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Piso $piso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->piso = $this->ambiente('Ambiente 1', 1)->piso;
    }

    private function url(?Piso $piso = null, string $resto = ''): string
    {
        return '/api/infraestructura/pisos/'.($piso ?? $this->piso)->id.'/plano'.$resto;
    }

    private function agregar(Piso $piso, string $nombre): Ambiente
    {
        return app(ServicioInfraestructura::class)->crearAmbiente($piso, [
            'nombre' => $nombre, 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
        ]);
    }

    public function test_al_abrirlo_por_primera_vez_hay_un_contenedor_por_ambiente_en_grilla(): void
    {
        foreach (range(2, 8) as $n) {
            $this->agregar($this->piso, "Ambiente {$n}");
        }

        $plano = $this->getJson($this->url())->assertOk()->json('data');

        // 8 ambientes; el área común es el lienzo, no un contenedor (RN-24).
        $this->assertCount(8, $plano['ambientes']);
        $this->assertNotNull($plano['area_comun_id']);
        $this->assertSame([40, 40, 260, 180], [$plano['ambientes'][0]['x'], $plano['ambientes'][0]['y'], $plano['ambientes'][0]['ancho'], $plano['ambientes'][0]['alto']]);
        $this->assertSame([40, 260], [$plano['ambientes'][4]['x'], $plano['ambientes'][4]['y']]); // segunda fila
        $this->assertSame(0, $plano['version']);
        $this->assertTrue($plano['puede_editar']);
        $this->assertNull(Ambiente::where('nombre', 'Ambiente 1')->value('plano_x')); // la grilla no se guarda al abrir
    }

    public function test_guarda_la_disposicion_y_un_ambiente_nuevo_ocupa_una_celda_libre(): void
    {
        $uno = Ambiente::where('nombre', 'Ambiente 1')->sole();
        $this->putJson($this->url(), ['version' => 0, 'ambientes' => [['id' => $uno->id, 'x' => 40, 'y' => 40, 'ancho' => 600, 'alto' => 200]]])
            ->assertOk()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.ambientes.0.ancho', 600);
        $this->assertDatabaseHas('auditorias', ['auditable_tipo' => 'ambiente', 'auditable_id' => $uno->id, 'evento' => 'actualizado']);

        // Creado desde el plano (con el formulario de ambientes): aparece sin chocar con el ancho de 600.
        $this->agregar($this->piso, 'Ambiente 2');
        $this->getJson($this->url())->assertJsonPath('data.ambientes.1.x', 640);
    }

    public function test_rechaza_si_otro_usuario_guardo_antes_o_el_ambiente_es_de_otro_piso(): void
    {
        $uno = Ambiente::where('nombre', 'Ambiente 1')->sole();
        $contenedor = ['id' => $uno->id, 'x' => 0, 'y' => 0, 'ancho' => 300, 'alto' => 200];
        $this->putJson($this->url(), ['version' => 0, 'ambientes' => [$contenedor]])->assertOk();

        $this->putJson($this->url(), ['version' => 0, 'ambientes' => [$contenedor]])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Otro usuario guardó este plano mientras lo editaba. Se cargó la versión actual: repita sus cambios.');

        $ajeno = $this->ambiente('Ajeno', 2);
        $this->putJson($this->url(), ['version' => 1, 'ambientes' => [['id' => $ajeno->id] + $contenedor]])
            ->assertJsonValidationErrors(['ambientes' => 'Uno de los ambientes no pertenece a este piso.']);
        $this->putJson($this->url(), ['version' => 1, 'ambientes' => [['ancho' => 10] + $contenedor]])
            ->assertJsonValidationErrors(['ambientes.0.ancho' => 'Un contenedor es demasiado angosto o ancho.']);
    }

    public function test_sube_descarga_y_quita_la_imagen_de_fondo(): void
    {
        Storage::fake('local');

        $this->post($this->url(null, '/fondo'), ['archivo' => UploadedFile::fake()->image('plano.png', 800, 600)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.tiene_fondo', true)
            ->assertJsonPath('data.version', 1);
        $ruta = $this->piso->fresh()->plano_fondo_ruta;
        Storage::disk('local')->assertExists($ruta);
        $this->get($this->url(null, '/fondo'))->assertOk();

        $this->post($this->url(null, '/fondo'), ['archivo' => UploadedFile::fake()->create('plano.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors(['archivo' => 'Use una imagen PNG o JPG, o un PDF.']);
        $this->post($this->url(null, '/fondo'), ['archivo' => UploadedFile::fake()->image('enorme.jpg')->size(10241)], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors(['archivo' => 'El archivo no puede pasar de 10 MB.']);

        $this->deleteJson($this->url(null, '/fondo'))->assertOk()->assertJsonPath('data.tiene_fondo', false);
        Storage::disk('local')->assertMissing($ruta);
        $this->get($this->url(null, '/fondo'))->assertNotFound();
    }

    public function test_el_fondo_empieza_en_la_esquina_de_los_ambientes_y_se_ajusta_al_guardar(): void
    {
        Storage::fake('local');
        $uno = Ambiente::where('nombre', 'Ambiente 1')->sole();
        $this->putJson($this->url(), ['version' => 0, 'ambientes' => [['id' => $uno->id, 'x' => -200, 'y' => -150, 'ancho' => 300, 'alto' => 200]]])->assertOk();

        $this->post($this->url(null, '/fondo'), ['archivo' => UploadedFile::fake()->image('plano.png', 800, 600)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.fondo', ['x' => -200, 'y' => -150, 'ancho' => null]);

        $contenedor = ['id' => $uno->id, 'x' => -200, 'y' => -150, 'ancho' => 300, 'alto' => 200];
        $this->putJson($this->url(), ['version' => 2, 'ambientes' => [$contenedor], 'fondo' => ['x' => -230, 'y' => -180, 'ancho' => 1200]])
            ->assertOk()
            ->assertJsonPath('data.fondo', ['x' => -230, 'y' => -180, 'ancho' => 1200]);
        // Reemplazar la imagen conserva el ajuste.
        $this->post($this->url(null, '/fondo'), ['archivo' => UploadedFile::fake()->image('otro.png', 800, 600)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.fondo', ['x' => -230, 'y' => -180, 'ancho' => 1200]);
        $this->putJson($this->url(), ['version' => 4, 'ambientes' => [$contenedor], 'fondo' => ['x' => 0, 'y' => 0, 'ancho' => 20]])
            ->assertJsonValidationErrors(['fondo.ancho' => 'La imagen de fondo es demasiado chica o grande.']);

        $this->deleteJson($this->url(null, '/fondo'))->assertOk()->assertJsonPath('data.fondo', null);
    }

    /** Un muro de 300 con una puerta, y una escalera. */
    private function dibujo(array $cambios = []): array
    {
        return $cambios + [
            'mostrar_fondo' => false,
            'muros' => [['id' => 1, 'x1' => 0, 'y1' => 0, 'x2' => 300, 'y2' => 0, 'exterior' => true]],
            'aberturas' => [['id' => 2, 'muro' => 1, 'tipo' => 'puerta', 'centro' => 100, 'ancho' => 40, 'giro' => 0]],
            'escaleras' => [['id' => 3, 'x' => 50, 'y' => 60, 'ancho' => 80, 'alto' => 140, 'giro' => 1]],
        ];
    }

    public function test_guarda_el_dibujo_del_piso_con_su_propia_version(): void
    {
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.dibujo', null)->assertJsonPath('data.dibujo_version', 0);

        $this->putJson($this->url(null, '/dibujo'), ['version' => 0, 'dibujo' => $this->dibujo()])
            ->assertOk()
            ->assertJsonPath('data.dibujo_version', 1)
            ->assertJsonPath('data.version', 0)
            ->assertJsonPath('data.dibujo.muros.0.x2', 300)
            ->assertJsonPath('data.dibujo.aberturas.0.tipo', 'puerta')
            ->assertJsonPath('data.dibujo.escaleras.0.giro', 1);
        // La auditoría dice quién dibujó, sin guardar cada muro.
        $cambio = DB::table('auditorias')->where(['auditable_tipo' => 'piso', 'auditable_id' => $this->piso->id, 'evento' => 'actualizado'])->sole();
        $this->assertStringContainsString('plano_dibujo_version', $cambio->valores_nuevos);
        $this->assertStringNotContainsString('muros', $cambio->valores_nuevos);

        // Mover ambientes no toca el dibujo ni choca con quien dibuja.
        $this->putJson($this->url(), ['version' => 0, 'ambientes' => []])->assertOk()->assertJsonPath('data.dibujo_version', 1);
        $this->putJson($this->url(null, '/dibujo'), ['version' => 0, 'dibujo' => null])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Otro usuario guardó el dibujo de este piso mientras usted dibujaba.');

        // Un dibujo sin nada es lo mismo que no tener dibujo.
        $this->putJson($this->url(null, '/dibujo'), ['version' => 1, 'dibujo' => $this->dibujo(['muros' => [], 'aberturas' => [], 'escaleras' => []])])
            ->assertOk()->assertJsonPath('data.dibujo', null)->assertJsonPath('data.dibujo_version', 2);
        $this->putJson($this->url(null, '/dibujo'), ['version' => 2, 'dibujo' => null])->assertOk();
    }

    public function test_un_plano_generado_guarda_el_dibujo_y_acomoda_los_ambientes_a_la_vez(): void
    {
        $uno = Ambiente::where('nombre', 'Ambiente 1')->sole();
        $lugar = ['id' => $uno->id, 'x' => 40, 'y' => 40, 'ancho' => 400, 'alto' => 200];
        $guardar = fn (array $ambientes) => $this->putJson($this->url(null, '/dibujo'), ['version' => 0, 'dibujo' => $this->dibujo(), 'ambientes' => $ambientes, 'dispositivos' => []]);

        // Si un ambiente no es del piso, tampoco queda el dibujo.
        $guardar([['id' => $this->ambiente('Ajeno', 2)->id] + $lugar])->assertJsonValidationErrors(['ambientes' => 'Uno de los ambientes no pertenece a este piso.']);
        $this->assertNull($this->piso->fresh()->plano_dibujo);

        $guardar([$lugar])->assertOk()
            ->assertJsonPath('data.ambientes.0.ancho', 400)
            ->assertJsonPath('data.dibujo_version', 1)
            ->assertJsonPath('data.version', 1);
    }

    public function test_rechaza_un_dibujo_con_puertas_fuera_de_su_muro_o_datos_incompletos(): void
    {
        $guardar = fn (array $cambios) => $this->putJson($this->url(null, '/dibujo'), ['version' => 0, 'dibujo' => $this->dibujo($cambios)]);
        $puerta = $this->dibujo()['aberturas'][0];

        $fuera = ['dibujo.aberturas' => 'Una puerta o ventana está fuera de su muro.'];
        $guardar(['aberturas' => [['centro' => 290] + $puerta]])->assertJsonValidationErrors($fuera);
        $guardar(['aberturas' => [['muro' => 9] + $puerta]])->assertJsonValidationErrors($fuera);
        $guardar(['aberturas' => [['tipo' => 'portón'] + $puerta]])->assertJsonValidationErrors(['dibujo.aberturas.0.tipo']);
        $guardar(['aberturas' => [['id' => 1] + $puerta]])->assertJsonValidationErrors(['dibujo' => 'El dibujo tiene elementos repetidos: recargue el plano.']);
        $guardar(['muros' => [['x2' => 0] + $this->dibujo()['muros'][0]], 'aberturas' => []])->assertJsonValidationErrors(['dibujo.muros' => 'Un muro no tiene largo.']);
        $this->putJson($this->url(null, '/dibujo'), ['version' => 0, 'dibujo' => ['mostrar_fondo' => true]])->assertJsonValidationErrors(['dibujo.muros']);
        $this->putJson($this->url(null, '/dibujo'), ['version' => 0])->assertJsonValidationErrors(['dibujo']);
        $this->assertNull($this->piso->fresh()->plano_dibujo);
    }

    public function test_copia_la_disposicion_de_otro_piso_por_nombre_de_ambiente(): void
    {
        $origen = $this->ambiente('Laboratorio', 2)->piso;
        $this->agregar($origen, 'Ambiente 1');
        $modelo = Ambiente::where('piso_id', $origen->id)->where('nombre', 'Ambiente 1')->sole();
        $modelo->forceFill(['plano_x' => 500, 'plano_y' => 300, 'plano_ancho' => 400, 'plano_alto' => 250])->save();
        $this->agregar($this->piso, 'Depósito');

        $this->postJson($this->url(null, '/copiar'), ['piso_id' => $origen->id])
            ->assertOk()
            ->assertJsonPath('copiados', 1)
            ->assertJsonPath('data.ambientes.0.nombre', 'Ambiente 1')
            ->assertJsonPath('data.ambientes.0.x', 500)
            ->assertJsonPath('data.ambientes.0.ancho', 400);
        $this->assertSame(2, Ambiente::where('piso_id', $this->piso->id)->where('es_area_comun', false)->count());

        $this->postJson($this->url(null, '/copiar'), ['piso_id' => $this->piso->id])->assertJsonValidationErrors(['piso_id' => 'Elija otro piso.']);
    }

    public function test_consulta_ve_el_plano_pero_no_lo_edita_y_fuera_de_su_ambito_no_lo_ve(): void
    {
        $this->actingAs($this->conRol('Consulta', 'piso', $this->piso->id));
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.puede_editar', false);
        $this->putJson($this->url(), ['version' => 0, 'ambientes' => []])->assertForbidden();
        $this->deleteJson($this->url(null, '/fondo'))->assertForbidden();
        $this->putJson($this->url(null, '/dibujo'), ['version' => 0, 'dibujo' => null])->assertForbidden();

        $otro = $this->ambiente('Otro', 3)->piso;
        $this->getJson($this->url($otro))->assertForbidden();

        // El técnico edita su piso y puede copiar de cualquier piso que vea.
        $this->actingAs($this->conRol('Encargado de red', 'piso', $this->piso->id));
        $this->postJson($this->url(null, '/copiar'), ['piso_id' => $otro->id])
            ->assertJsonValidationErrors(['piso_id' => 'El otro piso no tiene ambientes acomodados con los mismos nombres.']);
        $this->putJson($this->url($otro), ['version' => 0, 'ambientes' => []])->assertForbidden();
    }
}
