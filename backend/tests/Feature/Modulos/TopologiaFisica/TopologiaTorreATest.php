<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaLogica\Modelos\AsociacionInalambrica;
use Database\Seeders\TopologiaTorreASeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

/** Simulación de una red real en la Torre A: racks armados, cableado estructurado, fibra al núcleo, DHCP y Wi-Fi. */
class TopologiaTorreATest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const AMBIENTES = [
        0 => ['Cuarto de telecomunicaciones', 'Laboratorio de Computación 1', 'Laboratorio de Computación 2', 'Secretaría y Kardex', 'Sala de Docentes', 'Biblioteca'],
        1 => ['Direccion', 'Área Desarrollo de Software', 'Centro de Procesamiento de Datos', 'Área de Redes Wan-Lan', 'Área Soporte y Mantenimiento', 'CuartoRedes'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $servicio = app(ServicioInfraestructura::class);
        $edificio = $servicio->crearEdificio($servicio->crearSede(['nombre' => 'Campus Villa Esperanza', 'codigo' => 'CVE']), ['nombre' => TopologiaTorreASeeder::EDIFICIO, 'codigo' => 'T-A']);
        foreach (self::AMBIENTES as $nivel => $nombres) {
            $piso = $servicio->crearPiso($edificio, ['nombre' => "Nivel {$nivel}", 'nivel' => $nivel]);
            foreach ($nombres as $i => $nombre) {
                $piso->ambientes()->create([
                    'nombre' => $nombre, 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
                    'plano_x' => 40 + 260 * ($i % 3), 'plano_y' => $i < 3 ? 30 : 335, 'plano_ancho' => 255, 'plano_alto' => 180,
                ]);
            }
        }
    }

    public function test_arma_los_racks_y_todos_los_equipos_salen_a_internet(): void
    {
        $this->seed(TopologiaTorreASeeder::class);

        $cpd = Dispositivo::whereHas('ambiente', fn ($q) => $q->where('nombre', 'Centro de Procesamiento de Datos'))
            ->whereHas('modelo', fn ($q) => $q->where('nombre', 'Rack 42U'))->firstOrFail();
        $this->assertSame(7, Dispositivo::where('rack_id', $cpd->id)->count());
        $this->assertSame(0, Dispositivo::where('estado', '!=', Dispositivo::EN_USO)->count());

        // Sin rosetas en esta versión: cada equipo llega al switch por el patch panel.
        $this->assertFalse(Dispositivo::whereHas('modelo.tipo', fn ($q) => $q->where('icono', 'punto_red'))->exists());
        $pc = Dispositivo::whereHas('ambiente', fn ($q) => $q->where('nombre', 'Laboratorio de Computación 2'))
            ->whereHas('modelo.tipo', fn ($q) => $q->where('icono', 'pc'))->firstOrFail();
        $ip = $this->getJson("/api/topologia/dispositivos/{$pc->id}/ip")->assertOk()->json('data');
        $this->assertSame(['dhcp', '172.16.0.1', true], [$ip['origen'], $ip['puerta_enlace'], $ip['internet']]);

        $laptop = Dispositivo::whereHas('modelo.tipo', fn ($q) => $q->where('icono', 'laptop'))->firstOrFail();
        $this->assertSame('dhcp', $this->getJson("/api/topologia/dispositivos/{$laptop->id}/ip")->json('data.origen'));
        $this->assertSame(5, AsociacionInalambrica::count());
        // Dos subidas de fibra al núcleo: patch cord, troncal entre ODF y patch cord.
        $this->assertSame(6, Conexion::whereHas('tipoCable', fn ($q) => $q->where('medio', 'fibra'))->count());
    }

    public function test_no_simula_sobre_un_edificio_con_equipos(): void
    {
        $this->seed(TopologiaTorreASeeder::class);
        $total = Dispositivo::count();

        $this->seed(TopologiaTorreASeeder::class);

        $this->assertSame($total, Dispositivo::count());
    }
}
