<?php

namespace Tests\Feature\Modulos\Dispositivos;

use App\Modulos\Dispositivos\Modelos\Adjunto;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class MantenimientosTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/dispositivos';

    private Usuario $admin;

    private Ambiente $sala;

    private Dispositivo $servidor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->sembrarInventario();
        $this->actingAs($this->admin = $this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala de servidores', 1);
        $this->servidor = $this->registrarEn($this->sala, $this->modeloDe('Servidor', 'Dell', 'PowerEdge R740'), ['nombre' => 'SRV-01']);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'tipo' => 'correctivo', 'tipo_ejecutor' => 'externo', 'proveedor' => 'Servicios SRL',
            'fecha_inicio' => now()->subDays(3)->toDateString(), 'descripcion' => 'Cambio de fuente de poder',
        ], $cambios);
    }

    private function mantenimientos(): string
    {
        return self::URL."/{$this->servidor->id}/mantenimientos";
    }

    public function test_registra_un_mantenimiento_con_su_evento_y_luego_lo_cierra(): void
    {
        $id = $this->postJson($this->mantenimientos(), $this->datos())
            ->assertCreated()
            ->assertJsonPath('data.responsable', $this->admin->nombre)
            ->assertJsonPath('data.fecha_fin', null)
            ->json('data.id');

        $this->assertDatabaseHas('eventos_dispositivo', [
            'dispositivo_id' => $this->servidor->id, 'tipo_evento' => 'mantenimiento', 'motivo' => 'Cambio de fuente de poder',
        ]);

        $this->putJson($this->mantenimientos()."/{$id}", $this->datos([
            'fecha_fin' => now()->toDateString(), 'resultado' => 'Operativo', 'tipo_ejecutor' => 'interno',
        ]))
            ->assertOk()
            ->assertJsonPath('data.resultado', 'Operativo')
            ->assertJsonPath('data.proveedor', null);
        $this->getJson($this->mantenimientos())->assertJsonPath('data.*.id', [$id]);
    }

    public function test_valida_los_datos_del_mantenimiento(): void
    {
        $this->postJson($this->mantenimientos(), $this->datos(['proveedor' => null, 'descripcion' => '']))
            ->assertJsonValidationErrors([
                'proveedor' => 'Indique el proveedor externo.',
                'descripcion' => 'Describa el mantenimiento.',
            ]);
        $this->postJson($this->mantenimientos(), $this->datos(['fecha_inicio' => now()->addDay()->toDateString()]))
            ->assertJsonValidationErrors(['fecha_inicio' => 'La fecha de inicio no puede ser futura.']);
        $this->postJson($this->mantenimientos(), $this->datos(['fecha_fin' => now()->subDays(5)->toDateString()]))
            ->assertJsonValidationErrors(['fecha_fin' => 'La fecha de fin no puede ser anterior al inicio.']);
    }

    public function test_adjunta_hasta_cinco_imagenes_o_pdf_de_cinco_mb(): void
    {
        $url = self::URL."/{$this->servidor->id}/adjuntos";
        $this->postJson($url, ['archivo' => UploadedFile::fake()->create('informe.docx', 10)])
            ->assertJsonValidationErrors(['archivo' => 'Solo se admiten imágenes (JPG, PNG, WebP) o PDF.']);
        $this->postJson($url, ['archivo' => UploadedFile::fake()->create('grande.pdf', 5121, 'application/pdf')])
            ->assertJsonValidationErrors(['archivo' => 'El archivo no puede pasar de 5 MB.']);

        foreach (range(1, 5) as $i) {
            $this->postJson($url, ['archivo' => UploadedFile::fake()->image("foto{$i}.jpg")])->assertCreated();
        }
        $this->postJson($url, ['archivo' => UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf')])
            ->assertJsonValidationErrors(['archivo' => 'Ya tiene 5 archivos: elimine uno para subir otro.']);

        $adjunto = Adjunto::first();
        Storage::disk('local')->assertExists($adjunto->ruta);
        $this->getJson($url)->assertJsonCount(5, 'data')->assertJsonPath('data.0.nombre', 'foto1.jpg');
        $this->get("/api/adjuntos/{$adjunto->id}")->assertOk()->assertDownload('foto1.jpg');

        $this->deleteJson("/api/adjuntos/{$adjunto->id}")->assertNoContent();
        Storage::disk('local')->assertMissing($adjunto->ruta);
        $this->postJson($url, ['archivo' => UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf')])->assertCreated();
    }

    public function test_el_mantenimiento_tiene_sus_propios_adjuntos(): void
    {
        $id = $this->postJson($this->mantenimientos(), $this->datos())->json('data.id');

        $this->postJson($this->mantenimientos()."/{$id}/adjuntos", ['archivo' => UploadedFile::fake()->create('informe.pdf', 200, 'application/pdf')])
            ->assertCreated();

        $this->getJson($this->mantenimientos())->assertJsonPath('data.0.adjuntos.0.nombre', 'informe.pdf');
        $this->getJson(self::URL."/{$this->servidor->id}/adjuntos")->assertJsonCount(0, 'data');
    }

    public function test_permisos_y_dispositivo_dado_de_baja(): void
    {
        $adjunto = $this->postJson(self::URL."/{$this->servidor->id}/adjuntos", ['archivo' => UploadedFile::fake()->image('a.png')])->json('data.id');
        $otro = $this->ambiente('Oficina', 2);

        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->sala->id));
        $this->getJson($this->mantenimientos())->assertOk();
        $this->get("/api/adjuntos/{$adjunto}")->assertOk();
        $this->postJson($this->mantenimientos(), $this->datos())->assertForbidden();
        $this->deleteJson("/api/adjuntos/{$adjunto}")->assertForbidden();

        $this->actingAs($this->conRol('Consulta', 'ambiente', $otro->id));
        $this->get("/api/adjuntos/{$adjunto}")->assertForbidden();

        $this->actingAs($this->conRol(self::OPERADOR, 'ambiente', $this->sala->id));
        $this->postJson($this->mantenimientos(), $this->datos())->assertCreated();

        $this->servidor->forceFill(['estado' => Dispositivo::DADO_DE_BAJA])->save();
        $this->postJson($this->mantenimientos(), $this->datos())
            ->assertJsonValidationErrors(['dispositivo' => 'El dispositivo está dado de baja y no se modifica.']);
    }
}
