<?php

namespace Tests\Feature\Modulos\Infraestructura;

use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Copiar la distribución o trasladar todo un piso (la mudanza de la UTIC del 2.º al 1.er piso). */
class TrasladoPisoTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $utic;

    private Piso $origen;

    private Piso $vacio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->utic = $this->ambiente('UTIC', 2);
        $this->origen = $this->utic->piso;
        $this->vacio = app(ServicioInfraestructura::class)->crearPiso($this->origen->edificio, ['nombre' => 'Piso 1', 'nivel' => 1]);
    }

    private function url(?Piso $piso = null): string
    {
        return '/api/infraestructura/pisos/'.($piso ?? $this->origen)->id.'/traslado';
    }

    private function conectar(Dispositivo $a, Dispositivo $b): void
    {
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $a->interfaces()->value('id'), 'cara' => null],
            'b' => ['interfaz_id' => $b->interfaces()->value('id'), 'cara' => null],
        ])->assertCreated();
    }

    private function conFondo(Piso $piso): string
    {
        $this->post("/api/infraestructura/pisos/{$piso->id}/plano/fondo", ['archivo' => UploadedFile::fake()->image('plano.png', 800, 600)], ['Accept' => 'application/json'])->assertOk();

        return $piso->fresh()->plano_fondo_ruta;
    }

    private function conDibujo(Piso $piso, int $largo): void
    {
        $this->putJson("/api/infraestructura/pisos/{$piso->id}/plano/dibujo", ['version' => 0, 'dibujo' => [
            'mostrar_fondo' => false, 'aberturas' => [], 'escaleras' => [],
            'muros' => [['id' => 1, 'x1' => 0, 'y1' => 0, 'x2' => $largo, 'y2' => 0, 'exterior' => true]],
        ]])->assertOk();
    }

    public function test_el_dibujo_del_plano_se_copia_se_traslada_o_se_intercambia(): void
    {
        $largo = fn (Piso $piso) => $piso->fresh()->plano_dibujo['muros'][0]['x2'] ?? null;
        $this->conDibujo($this->origen, 200);
        $this->getJson($this->url())->assertJsonPath('data.tiene_dibujo', true);

        $this->postJson($this->url(), ['accion' => 'copiar', 'nuevo_piso' => ['edificio_id' => $this->origen->edificio_id, 'nombre' => 'Piso 8', 'nivel' => 8]])->assertOk();
        $this->assertSame([200, 200], [$largo($this->origen), $largo(Piso::where('nivel', 8)->sole())]);

        $this->conDibujo($this->vacio, 100);
        $this->postJson($this->url(), ['accion' => 'intercambiar', 'destino_piso_id' => $this->vacio->id, 'motivo' => 'Cambio'])->assertOk();
        $this->assertSame([100, 200], [$largo($this->origen), $largo($this->vacio)]);

        // De vuelta, trasladando: el que se vacía queda sin dibujo.
        $this->postJson(str_replace("/{$this->origen->id}/", "/{$this->vacio->id}/", $this->url()), ['accion' => 'trasladar', 'destino_piso_id' => $this->origen->id, 'motivo' => 'Vuelta'])->assertOk();
        $this->assertSame([200, null], [$largo($this->origen), $largo($this->vacio)]);
    }

    public function test_trasladar_lleva_ambientes_equipos_cables_fondo_y_forma_de_los_cables(): void
    {
        app(ServicioNomenclatura::class)->guardar('dispositivo', '{tipo}-{piso}-{n:2}');
        $switch = $this->registrarEn($this->utic, $this->modeloDe('Switch', 'Cisco', 'C9200', [['Gi1', 'cobre']]), ['nombre' => 'SW-2-01']);
        $pc = $this->registrarEn($this->utic, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['Gi1', 'cobre']]), ['nombre' => 'PC-2-07']);
        $comun = $this->origen->ambientes()->where('es_area_comun', true)->sole();
        $ap = $this->registrarEn($comun, $this->modeloDe('Access point', 'Ubiquiti', 'U6', [['Eth', 'cobre']]), ['nombre' => 'AP pasillo']);
        $this->conectar($switch, $pc);
        DB::table('trazos_cables')->insert(['vista' => "piso:{$this->origen->id}", 'enlace' => 'x', 'puntos' => '[]']);
        $ruta = $this->conFondo($this->origen);

        $this->postJson($this->url(), [
            'accion' => 'trasladar', 'destino_piso_id' => $this->vacio->id, 'motivo' => 'Mudanza de la UTIC',
            'renombrar' => true, 'dar_de_baja_origen' => true,
        ])->assertOk()
            ->assertJsonPath('data.piso.id', $this->vacio->id)
            ->assertJsonPath('data.dispositivos', 3)
            ->assertJsonPath('data.renombrados', 2);

        $this->assertSame($this->vacio->id, $this->utic->fresh()->piso_id);
        $this->assertSame($this->vacio->ambientes()->where('es_area_comun', true)->value('id'), $ap->fresh()->ambiente_id);
        $this->assertSame(['SW-1-01', 'PC-1-07', 'AP pasillo'], [$switch->fresh()->nombre, $pc->fresh()->nombre, $ap->fresh()->nombre]);
        $this->assertSame(1, DB::table('conexiones')->whereNull('fin_en')->count());
        $this->assertDatabaseHas('eventos_dispositivo', [
            'dispositivo_id' => $pc->id, 'tipo_evento' => 'cambio_ubicacion', 'motivo' => 'Mudanza de la UTIC',
            'ambiente_origen_id' => $this->utic->id, 'ambiente_destino_id' => $this->utic->id,
        ]);
        $this->assertSame($ruta, $this->vacio->fresh()->plano_fondo_ruta);
        $this->assertNull($this->origen->fresh()->plano_fondo_ruta);
        Storage::disk('local')->assertExists($ruta);
        $this->assertDatabaseHas('trazos_cables', ['vista' => "piso:{$this->vacio->id}", 'enlace' => 'x']);
        $this->assertNotNull($this->origen->fresh()->dado_de_baja_en);
    }

    public function test_intercambiar_pisos_ocupados_lleva_cada_uno_al_otro_sin_mezclar(): void
    {
        app(ServicioNomenclatura::class)->guardar('dispositivo', '{tipo}-{piso}-{n:2}');
        $sec2 = $this->origen->ambientes()->create(['nombre' => 'Secretaría', 'tipo_ambiente_id' => $this->utic->tipo_ambiente_id]);
        $sec1 = $this->vacio->ambientes()->create(['nombre' => 'Secretaría', 'tipo_ambiente_id' => $this->utic->tipo_ambiente_id]);
        $switch = $this->registrarEn($this->utic, $this->modeloDe('Switch', 'Cisco', 'C9200', [['Gi1', 'cobre']]), ['nombre' => 'SW-2-01']);
        $otro = $this->registrarEn($sec1, $this->modeloDe('Switch', 'Cisco', 'C9300', [['Gi1', 'cobre']]), ['nombre' => 'SW-1-01']);
        $this->conectar($switch, $otro);
        DB::table('trazos_cables')->insert([
            ['vista' => "piso:{$this->origen->id}", 'enlace' => 'del-2', 'puntos' => '[]'],
            ['vista' => "piso:{$this->vacio->id}", 'enlace' => 'del-1', 'puntos' => '[]'],
        ]);
        $fondo2 = $this->conFondo($this->origen);
        $fondo1 = $this->conFondo($this->vacio);

        $this->postJson($this->url(), ['accion' => 'intercambiar', 'destino_piso_id' => $this->vacio->id, 'motivo' => 'Cambio de oficinas', 'renombrar' => true])
            ->assertOk()
            ->assertJsonPath('data.ambientes', 3)
            ->assertJsonPath('data.dispositivos', 2)
            ->assertJsonPath('data.renombrados', 2);

        $this->assertSame([$this->vacio->id, $this->vacio->id, $this->origen->id], [$this->utic->fresh()->piso_id, $sec2->fresh()->piso_id, $sec1->fresh()->piso_id]);
        $this->assertSame(['Secretaría', 'Secretaría'], [$sec2->fresh()->nombre, $sec1->fresh()->nombre]);
        $this->assertSame(['SW-1-01', 'SW-2-01'], [$switch->fresh()->nombre, $otro->fresh()->nombre]);
        $this->assertSame(1, DB::table('conexiones')->whereNull('fin_en')->count());
        $this->assertSame([$fondo2, $fondo1], [$this->vacio->fresh()->plano_fondo_ruta, $this->origen->fresh()->plano_fondo_ruta]);
        $this->assertDatabaseHas('trazos_cables', ['vista' => "piso:{$this->vacio->id}", 'enlace' => 'del-2']);
        $this->assertDatabaseHas('trazos_cables', ['vista' => "piso:{$this->origen->id}", 'enlace' => 'del-1']);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $otro->id, 'motivo' => 'Cambio de oficinas', 'tipo_evento' => 'cambio_ubicacion']);

        $this->postJson($this->url(), ['accion' => 'intercambiar', 'nuevo_piso' => ['edificio_id' => $this->origen->edificio_id, 'nombre' => 'X', 'nivel' => 9], 'motivo' => 'x'])
            ->assertJsonValidationErrors(['destino_piso_id', 'nuevo_piso']);
    }

    public function test_el_resumen_cuenta_lo_que_se_llevaria_y_los_cables_a_otros_pisos(): void
    {
        $switch = $this->registrarEn($this->utic, $this->modeloDe('Switch', 'Cisco', 'C9200', [['Gi1', 'cobre'], ['Gi2', 'cobre']]));
        $pc = $this->registrarEn($this->utic, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['Gi1', 'cobre']]));
        $core = $this->registrarEn($this->ambiente('Cuarto de equipos', 0), $this->modeloDe('Switch', 'Cisco', 'C9300', [['Te1', 'cobre']]));
        $this->conectar($switch, $pc);
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $switch->interfaces()->where('nombre', 'Gi2')->value('id'), 'cara' => null],
            'b' => ['interfaz_id' => $core->interfaces()->value('id'), 'cara' => null],
        ])->assertCreated();

        $this->getJson($this->url())->assertOk()->assertJson(['data' => [
            'ambientes' => 1, 'dispositivos' => 2, 'racks' => 0, 'cables' => 1, 'cables_externos' => 1, 'tiene_fondo' => false,
        ]]);
    }

    public function test_copiar_crea_la_misma_distribucion_en_un_piso_nuevo_sin_los_equipos(): void
    {
        $this->utic->forceFill(['plano_x' => 10, 'plano_y' => 20, 'plano_ancho' => 300, 'plano_alto' => 200, 'codigo' => 'UT'])->save();
        $pc = $this->registrarEn($this->utic, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['Gi1', 'cobre']]));
        $ruta = $this->conFondo($this->origen);

        $id = $this->postJson($this->url(), [
            'accion' => 'copiar', 'nuevo_piso' => ['edificio_id' => $this->origen->edificio_id, 'nombre' => 'Piso 3', 'nivel' => 3],
        ])->assertOk()->assertJsonPath('data.ambientes', 1)->json('data.piso.id');

        $copia = Piso::findOrFail($id);
        $ambiente = $copia->hijos()->sole();
        $this->assertSame(['UTIC', 'UT', 10, 20, 300, 200], [$ambiente->nombre, $ambiente->codigo, (int) $ambiente->plano_x, (int) $ambiente->plano_y, (int) $ambiente->plano_ancho, (int) $ambiente->plano_alto]);
        $this->assertNotSame($ruta, $copia->plano_fondo_ruta);
        Storage::disk('local')->assertExists([$ruta, $copia->plano_fondo_ruta]);
        $this->assertSame($this->utic->id, $pc->fresh()->ambiente_id);
        $this->assertSame($this->origen->id, $this->utic->fresh()->piso_id);
    }

    public function test_el_destino_debe_estar_vacio_y_trasladar_pide_motivo(): void
    {
        $this->postJson($this->url(), ['accion' => 'trasladar', 'destino_piso_id' => $this->vacio->id])
            ->assertJsonValidationErrors(['motivo' => 'Indique el motivo del traslado.']);
        $this->postJson($this->url(), ['accion' => 'copiar', 'destino_piso_id' => $this->origen->id])
            ->assertJsonValidationErrors(['destino_piso_id' => 'Elija otro piso.']);
        $this->postJson($this->url(), ['accion' => 'copiar', 'nuevo_piso' => ['edificio_id' => $this->origen->edificio_id, 'nombre' => 'Otro', 'nivel' => 1]])
            ->assertJsonValidationErrors(['nuevo_piso.nivel' => 'Ya existe un piso con ese nivel en el edificio.']);

        $this->vacio->ambientes()->create(['nombre' => 'Aula', 'tipo_ambiente_id' => $this->utic->tipo_ambiente_id]);
        $this->postJson($this->url(), ['accion' => 'trasladar', 'destino_piso_id' => $this->vacio->id, 'motivo' => 'Mudanza'])
            ->assertJsonValidationErrors(['destino_piso_id' => 'El piso destino ya tiene ambientes: elija un piso vacío o cree uno nuevo.']);
        $this->assertSame($this->origen->id, $this->utic->fresh()->piso_id);
    }

    public function test_sin_permiso_de_gestionar_el_piso_no_puede(): void
    {
        $this->actingAs($this->conRol(self::OPERADOR));

        $this->postJson($this->url(), ['accion' => 'copiar', 'destino_piso_id' => $this->vacio->id])->assertForbidden();
    }
}
