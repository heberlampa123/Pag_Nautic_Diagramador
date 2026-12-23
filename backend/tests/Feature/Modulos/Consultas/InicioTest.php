<?php

namespace Tests\Feature\Modulos\Consultas;

use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class InicioTest extends TestCase
{
    use ConInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    public function test_resume_equipos_puertos_edificios_y_movimientos_visibles(): void
    {
        $laboratorio = $this->ambiente('Laboratorio 3', 2);
        $oficina = $this->ambiente('Oficina 1', 3);
        $modelo = $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960');
        $this->registrarEn($laboratorio, $modelo, ['nombre' => 'SW-LAB']);
        $averiado = $this->registrarEn($oficina, $modelo, ['nombre' => 'SW-OFI']);
        $averiado->forceFill(['estado' => 'averiado'])->save();
        $this->registrarEn($oficina, $modelo, ['nombre' => 'SW-BAJA'])->forceFill(['estado' => 'dado_de_baja'])->save();

        $this->getJson('/api/inicio')
            ->assertOk()
            ->assertJsonPath('data.equipos.total', 2)
            ->assertJsonPath('data.equipos.estados', ['averiado' => 1, 'en_uso' => 1])
            ->assertJsonPath('data.equipos.sin_codigo', 2)
            ->assertJsonPath('data.puertos', ['total' => 4, 'ocupados' => 0])
            ->assertJsonPath('data.tipos.0.nombre', 'Switch')
            ->assertJsonPath('data.tipos.0.total', 2)
            ->assertJsonPath('data.atencion.*.nombre', ['SW-OFI'])
            ->assertJsonPath('data.atencion.0.lugar', 'Oficina 1 · Edificio B')
            ->assertJsonPath('data.edificios.0.pisos.0.estados', ['en_uso' => 1])
            ->assertJsonPath('data.edificios.0.pisos.1.estados', ['averiado' => 1])
            ->assertJsonCount(2, 'data.movimientos');

        // Quien solo ve un ambiente no recibe nada de los demás.
        $this->actingAs($this->conRol('Consulta', 'ambiente', $laboratorio->id));
        $this->getJson('/api/inicio')
            ->assertJsonPath('data.equipos.total', 1)
            ->assertJsonPath('data.movimientos.*.dispositivo.nombre', ['SW-LAB'])
            ->assertJsonCount(0, 'data.atencion');
    }

    public function test_exige_permiso_de_consulta(): void
    {
        $this->actingAs(Usuario::factory()->create());
        $this->getJson('/api/inicio')->assertForbidden();
    }
}
