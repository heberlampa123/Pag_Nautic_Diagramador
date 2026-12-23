<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class VlansTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/direccionamiento/vlans';

    private DominioDireccionamiento $institucional;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->institucional = DominioDireccionamiento::where('por_defecto', true)->sole();
    }

    private function crear(int $numero, ?DominioDireccionamiento $dominio = null): TestResponse
    {
        return $this->postJson(self::URL, [
            'dominio_direccionamiento_id' => ($dominio ?? $this->institucional)->id, 'numero' => $numero, 'nombre' => "VLAN {$numero}",
        ]);
    }

    public function test_el_numero_es_unico_dentro_de_su_dominio_pero_se_repite_en_otro(): void
    {
        $this->crear(10)->assertCreated()->assertJsonPath('data.dominio.nombre', 'Institucional')->assertJsonPath('data.puertos_count', 0);
        $this->crear(10)->assertJsonValidationErrors(['numero' => 'Ya existe una VLAN con ese número en el dominio.']);
        $this->crear(4095)->assertJsonValidationErrors(['numero']);

        $caranavi = DominioDireccionamiento::create(['nombre' => 'Subsede Caranavi']);
        $this->crear(10, $caranavi)->assertCreated();

        $this->getJson(self::URL.'?dominio_id='.$caranavi->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL)->assertJsonPath('data.*.numero', [10, 10]);
    }

    public function test_se_edita_sin_cambiar_de_dominio_y_no_se_elimina_si_tiene_subredes(): void
    {
        $id = $this->crear(20)->json('data.id');
        $this->putJson(self::URL."/{$id}", ['numero' => 21, 'nombre' => 'Voz'])->assertOk()->assertJsonPath('data.numero', 21);
        $this->putJson(self::URL."/{$id}", ['numero' => 21, 'nombre' => 'Voz', 'dominio_direccionamiento_id' => $this->institucional->id])
            ->assertJsonValidationErrors(['dominio_direccionamiento_id']);

        $this->institucional->subredes()->create(['vlan_id' => $id, 'red' => '10.0.21.0/24']);
        $this->deleteJson(self::URL."/{$id}")->assertJsonValidationErrors(['vlan']);

        $libre = $this->crear(30)->json('data.id');
        $this->deleteJson(self::URL."/{$libre}")->assertNoContent();
    }

    public function test_consulta_las_ve_pero_no_las_gestiona(): void
    {
        $this->actingAs($this->conRol('Consulta'));
        $this->getJson(self::URL)->assertOk();
        $this->crear(40)->assertForbidden();
    }
}
