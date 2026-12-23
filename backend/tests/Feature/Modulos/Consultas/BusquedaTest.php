<?php

namespace Tests\Feature\Modulos\Consultas;

use App\Compartido\Fechas;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class BusquedaTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $laboratorio;

    private Ambiente $oficina;

    private ModeloDispositivo $modelo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->laboratorio = $this->ambiente('Laboratorio 3', 2);
        $this->oficina = $this->ambiente('Oficina 1', 3);
        $this->modelo = $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960');
    }

    public function test_busca_dispositivos_y_ambientes_que_el_usuario_puede_ver(): void
    {
        $this->registrarEn($this->laboratorio, $this->modelo, ['nombre' => 'SW-LAB-01', 'codigo_patrimonial' => 'UPEA-77']);
        $this->registrarEn($this->oficina, $this->modelo, ['nombre' => 'SW-OFI-01']);

        $this->getJson('/api/busqueda?q=upea-77')
            ->assertOk()
            ->assertJsonPath('data.dispositivos.0.nombre', 'SW-LAB-01')
            ->assertJsonPath('data.dispositivos.0.ubicacion', 'Central / Edificio B / Piso 2 / Laboratorio 3');
        $this->getJson('/api/busqueda?q=laboratorio')
            ->assertJsonPath('data.ambientes.0.nombre', 'Laboratorio 3')
            ->assertJsonPath('data.ambientes.0.dispositivos', 1);
        $this->getJson('/api/busqueda?q=s')->assertJsonPath('data.dispositivos', []);

        // Consulta ve solo su ámbito.
        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->oficina->id));
        $this->getJson('/api/busqueda?q=sw-')
            ->assertJsonPath('data.dispositivos.*.nombre', ['SW-OFI-01'])
            ->assertJsonCount(0, 'data.ambientes');
    }

    public function test_el_inventario_filtra_por_lugar_marca_custodio_garantia_y_montaje(): void
    {
        $custodio = $this->custodio('Rosa Mamani');
        $lab = $this->registrarEn($this->laboratorio, $this->modelo, ['nombre' => 'SW-LAB', 'custodio_id' => $custodio->id, 'garantia_hasta' => Fechas::hoy()->addYear()->toDateString()]);
        $this->registrarEn($this->oficina, $this->modelo, ['nombre' => 'SW-OFI', 'garantia_hasta' => Fechas::hoy()->subDay()->toDateString()]);
        $otro = $this->registrarEn($this->oficina, $this->modeloDe('Router', 'MikroTik', 'hEX'), ['nombre' => 'RT-OFI']);
        $nombres = fn (string $filtros) => $this->getJson("/api/dispositivos?{$filtros}")->assertOk()->json('data.*.nombre');

        $this->assertEqualsCanonicalizing(['SW-LAB'], $nombres("piso_id={$this->laboratorio->piso_id}"));
        $this->assertEqualsCanonicalizing(['SW-OFI', 'RT-OFI'], $nombres("piso_id={$this->oficina->piso_id}"));
        $this->assertEqualsCanonicalizing(['SW-LAB', 'SW-OFI', 'RT-OFI'], $nombres("sede_id={$this->laboratorio->piso->edificio->sede_id}"));
        $this->assertEqualsCanonicalizing(['RT-OFI'], $nombres("marca_id={$otro->fabricante_id}"));
        $this->assertEqualsCanonicalizing(['RT-OFI'], $nombres("modelo_id={$otro->modelo_dispositivo_id}"));
        $this->assertEqualsCanonicalizing(['SW-LAB'], $nombres("custodio_id={$custodio->id}"));
        $this->assertEqualsCanonicalizing(['SW-LAB'], $nombres('buscar=rosa'));
        $this->assertEqualsCanonicalizing(['SW-LAB'], $nombres('garantia=vigente'));
        $this->assertEqualsCanonicalizing(['SW-OFI'], $nombres('garantia=vencida'));
        $this->assertEqualsCanonicalizing(['RT-OFI'], $nombres('garantia=sin_dato'));
        $this->assertEqualsCanonicalizing(['SW-LAB', 'SW-OFI', 'RT-OFI'], $nombres('montaje=sin_rack'));
        $this->assertSame([], $nombres('montaje=en_rack'));
    }
}
