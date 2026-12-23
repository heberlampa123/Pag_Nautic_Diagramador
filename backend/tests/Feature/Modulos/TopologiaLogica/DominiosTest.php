<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class DominiosTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/direccionamiento/dominios';

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    public function test_existe_el_dominio_institucional_por_defecto_y_el_administrador_crea_otro(): void
    {
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.nombre', ['Institucional'])
            ->assertJsonPath('data.0.por_defecto', true);

        $this->postJson(self::URL, ['nombre' => 'Subsede Caranavi'])
            ->assertCreated()
            ->assertJsonPath('data.por_defecto', false)
            ->assertJsonPath('data.vlans_count', 0);
        $this->postJson(self::URL, ['nombre' => 'Subsede Caranavi'])->assertJsonValidationErrors(['nombre' => 'Ya existe un dominio con ese nombre.']);
    }

    public function test_siempre_queda_un_solo_dominio_por_defecto(): void
    {
        $institucional = DominioDireccionamiento::where('por_defecto', true)->sole();
        $otro = $this->postJson(self::URL, ['nombre' => 'Subsede'])->json('data.id');

        $this->putJson(self::URL."/{$institucional->id}", ['nombre' => 'Institucional', 'por_defecto' => false])
            ->assertJsonValidationErrors(['por_defecto']);
        $this->putJson(self::URL."/{$otro}", ['nombre' => 'Subsede', 'por_defecto' => true])->assertOk();

        $this->assertSame([$otro], DominioDireccionamiento::where('por_defecto', true)->pluck('id')->all());
    }

    public function test_no_se_elimina_el_dominio_por_defecto_ni_uno_con_vlan(): void
    {
        $institucional = DominioDireccionamiento::where('por_defecto', true)->sole();
        $this->deleteJson(self::URL."/{$institucional->id}")->assertJsonValidationErrors(['dominio' => 'El dominio por defecto no puede eliminarse.']);

        $otro = DominioDireccionamiento::create(['nombre' => 'Subsede']);
        $otro->vlans()->create(['numero' => 10, 'nombre' => 'Datos']);
        $this->deleteJson(self::URL."/{$otro->id}")->assertJsonValidationErrors(['dominio']);

        $vacio = DominioDireccionamiento::create(['nombre' => 'Vacío']);
        $this->deleteJson(self::URL."/{$vacio->id}")->assertNoContent();
        $this->assertModelMissing($vacio);
    }

    public function test_el_tecnico_de_redes_los_ve_pero_solo_el_administrador_los_gestiona(): void
    {
        $this->actingAs($this->conRol('Encargado de red'));
        $this->getJson(self::URL)->assertOk();
        $this->postJson(self::URL, ['nombre' => 'Otro'])->assertForbidden();
    }
}
