<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class TiposCableTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/catalogo/tipos-cable';

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    /** Una conexión vigente que usa el tipo (y la categoría) dados. */
    private function usar(TipoCable $tipo, ?int $categoriaId = null): void
    {
        $conexion = new Conexion;
        $conexion->tipo_cable_id = $tipo->id;
        $conexion->categoria_cable_id = $categoriaId;
        $conexion->save();
    }

    public function test_lista_los_tipos_iniciales_con_sus_categorias(): void
    {
        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.nombre', ['Consola', 'Fibra monomodo', 'Fibra multimodo', 'STP', 'UTP'])
            ->assertJsonPath('data.4.medio', 'cobre')
            ->assertJsonPath('data.4.categorias.*.nombre', ['Cat5e', 'Cat6', 'Cat6A']);

        // Quien conecta también los ve, para elegir el cable (RN-44).
        $this->actingAs($this->conRol('Encargado de red'));
        $this->getJson(self::URL)->assertOk();
    }

    public function test_crea_y_edita_un_tipo_con_sus_categorias(): void
    {
        $id = $this->postJson(self::URL, ['nombre' => 'Fibra OM4', 'medio' => 'fibra', 'categorias' => [['nombre' => 'OM4']]])
            ->assertCreated()
            ->assertJsonPath('data.categorias.0.nombre', 'OM4')
            ->json('data.id');
        $om4 = TipoCable::find($id)->categorias()->sole();

        $this->putJson(self::URL."/{$id}", [
            'nombre' => 'Fibra multimodo OM4', 'medio' => 'fibra',
            'categorias' => [['id' => $om4->id, 'nombre' => 'OM4+'], ['nombre' => 'OM5']],
        ])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Fibra multimodo OM4')
            ->assertJsonPath('data.categorias.*.nombre', ['OM4+', 'OM5']);
        $this->assertSame('OM4+', $om4->fresh()->nombre);

        $this->putJson(self::URL."/{$id}", ['nombre' => 'Fibra multimodo OM4', 'medio' => 'fibra', 'categorias' => []])
            ->assertJsonPath('data.categorias', []);
        $this->assertDatabaseHas('auditorias', ['auditable_tipo' => 'tipo_cable', 'auditable_id' => $id]);
    }

    public function test_valida_nombre_medio_y_categorias(): void
    {
        $this->postJson(self::URL, ['nombre' => 'UTP', 'medio' => 'aire', 'categorias' => [['nombre' => 'Cat6'], ['nombre' => 'cat6 ']]])
            ->assertJsonValidationErrors([
                'nombre' => 'Ya existe un tipo de cable con ese nombre.',
                'medio' => 'Elija cobre, fibra o consola.',
                'categorias' => 'Hay categorías repetidas.',
            ]);

        $otro = TipoCable::where('nombre', 'STP')->sole()->categorias()->first();
        $this->putJson(self::URL.'/'.TipoCable::where('nombre', 'UTP')->value('id'), [
            'nombre' => 'UTP', 'medio' => 'cobre', 'categorias' => [['id' => $otro->id, 'nombre' => 'Robada']],
        ])->assertJsonValidationErrors(['categorias' => 'Una de las categorías no pertenece a este tipo de cable.']);
        $this->assertNotSame('Robada', $otro->fresh()->nombre);
    }

    public function test_lo_que_usan_las_conexiones_no_se_borra_ni_cambia_de_medio(): void
    {
        $utp = TipoCable::where('nombre', 'UTP')->sole();
        $cat6 = $utp->categorias()->where('nombre', 'Cat6')->sole();
        $this->usar($utp, $cat6->id);
        $categorias = $utp->categorias->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre])->all();

        $this->putJson(self::URL."/{$utp->id}", ['nombre' => 'UTP', 'medio' => 'fibra', 'categorias' => $categorias])
            ->assertJsonValidationErrors(['medio' => 'No puede cambiarse el medio: el tipo ya se usa en conexiones.']);
        $this->putJson(self::URL."/{$utp->id}", ['nombre' => 'UTP', 'medio' => 'cobre', 'categorias' => []])
            ->assertJsonValidationErrors(['categorias' => 'La categoría «Cat6» se usa en conexiones y no puede quitarse.']);
        $this->assertSame(3, $utp->categorias()->count());
        $this->deleteJson(self::URL."/{$utp->id}")
            ->assertJsonValidationErrors(['tipo' => 'El tipo de cable se usa en conexiones y no puede eliminarse.']);

        $consola = TipoCable::where('nombre', 'Consola')->sole();
        $this->deleteJson(self::URL."/{$consola->id}")->assertNoContent();
        $this->assertModelMissing($consola);
    }

    public function test_solo_el_administrador_gestiona(): void
    {
        $utp = TipoCable::where('nombre', 'UTP')->value('id');
        $this->actingAs($this->conRol('Encargado de red'));
        $this->postJson(self::URL, ['nombre' => 'X', 'medio' => 'cobre', 'categorias' => []])->assertForbidden();
        $this->putJson(self::URL."/{$utp}", ['nombre' => 'X', 'medio' => 'cobre', 'categorias' => []])->assertForbidden();
        $this->deleteJson(self::URL."/{$utp}")->assertForbidden();

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->getJson(self::URL)->assertOk();
    }
}
