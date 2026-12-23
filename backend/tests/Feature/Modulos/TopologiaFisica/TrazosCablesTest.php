<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Forma de los cables (puntos de quiebre), una por piso: la comparten la topología del piso y la de sus ambientes. */
class TrazosCablesTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $ambiente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->ambiente = $this->ambiente('Aula 101', 1);
    }

    public function test_quien_mueve_equipos_guarda_quita_y_ve_los_puntos_de_un_cable(): void
    {
        $this->actingAs($this->conRol('Encargado de red'));
        $piso = $this->ambiente->piso_id;

        $this->putJson("/api/topologia/pisos/{$piso}/trazos", ['enlace' => 'v3-7-9', 'puntos' => [['x' => 10.4, 'y' => 20], ['x' => 300, 'y' => 20]]])
            ->assertOk()
            ->assertJsonPath('data.v3-7-9.0', ['x' => 10, 'y' => 20]);
        $this->getJson("/api/topologia/pisos/{$piso}/fisico")->assertJsonPath('data.trazos.v3-7-9.1', ['x' => 300, 'y' => 20]);

        // Sin puntos vuelve a la forma automática.
        $this->putJson("/api/topologia/pisos/{$piso}/trazos", ['enlace' => 'v3-7-9', 'puntos' => []])->assertOk();
        $this->assertDatabaseMissing('trazos_cables', ['vista' => "piso:{$piso}", 'enlace' => 'v3-7-9']);
    }

    public function test_consulta_no_moldea_y_el_enlace_debe_ser_valido(): void
    {
        $this->actingAs($this->conRol('Consulta'));
        $this->putJson("/api/topologia/pisos/{$this->ambiente->piso_id}/trazos", ['enlace' => 'c5', 'puntos' => []])->assertForbidden();
        $this->getJson("/api/topologia/pisos/{$this->ambiente->piso_id}/fisico")->assertJsonPath('data.puede_moldear', false);

        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->putJson("/api/topologia/pisos/{$this->ambiente->piso_id}/trazos", ['enlace' => 'x; drop', 'puntos' => []])
            ->assertJsonValidationErrors('enlace');
    }
}
