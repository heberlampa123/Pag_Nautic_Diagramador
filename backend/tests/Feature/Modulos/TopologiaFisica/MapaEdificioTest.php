<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class MapaEdificioTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private Ambiente $oficina;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala de servidores', 0);
        $this->oficina = $this->ambiente('Oficinas', 1);
        $this->edificio = $this->sala->piso->edificio;
    }

    private function url(): string
    {
        return "/api/topologia/edificios/{$this->edificio->id}/mapa";
    }

    private function conectar(Dispositivo $a, Dispositivo $b, string $cable = 'UTP'): void
    {
        $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', $cable)->value('id'),
            'a' => ['interfaz_id' => $a->interfaces()->whereDoesntHave('extremos', fn ($q) => $q->where('activo', true))->value('id')],
            'b' => ['interfaz_id' => $b->interfaces()->whereDoesntHave('extremos', fn ($q) => $q->where('activo', true))->value('id')],
        ])->assertCreated();
    }

    public function test_muestra_los_pisos_con_el_resumen_de_cada_ambiente(): void
    {
        $switch = $this->registrarEn($this->sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Gi0/3', 'cobre']]));
        $this->registrarEn($this->sala, $this->modeloDe('Router', 'Cisco', 'ISR', [['Gi0/0', 'cobre']]));
        $this->registrarEn($this->sala, $this->modeloDe('Rack', 'APC', 'AR', []), ['capacidad_rack_u' => 42]);
        $pc = $this->registrarEn($this->oficina, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]));
        $this->registrarEn($this->oficina, $this->modeloDe('Laptop', 'Dell', 'Latitude', []), ['estado' => 'averiado']);
        $this->conectar($switch, $pc);

        $mapa = $this->getJson($this->url())->assertOk()->json('data');

        // Planta baja primero: la vista apila del nivel más bajo al más alto.
        $this->assertSame([0, 1], array_column($mapa['pisos'], 'nivel'));
        $sala = collect($mapa['pisos'][0]['ambientes'])->firstWhere('nombre', 'Sala de servidores')['resumen'];
        $this->assertSame([2, 1, 1, 1, 2], [$sala['equipos'], $sala['routers'], $sala['switches'], $sala['racks'], $sala['puertos_libres']]);
        $oficinas = collect($mapa['pisos'][1]['ambientes'])->firstWhere('nombre', 'Oficinas')['resumen'];
        $this->assertSame([2, 2, 1], [$oficinas['equipos'], $oficinas['finales'], $oficinas['alertas']]);
        $this->assertSame(['pisos' => 2, 'ambientes' => 2, 'equipos' => 4, 'troncales' => 1, 'puertos_libres' => 2], $mapa['totales']);
        $this->assertTrue($mapa['puede_gestionar']);
    }

    public function test_los_troncales_salen_de_los_cables_entre_ambientes_y_los_de_otro_edificio_son_externos(): void
    {
        $switch = $this->registrarEn($this->sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Te1', 'fibra'], ['Te2', 'fibra'], ['Te3', 'fibra']]));
        $otro = $this->registrarEn($this->oficina, $this->modeloDe('Switch', 'Cisco', 'C9200', [['Te1', 'fibra'], ['Te2', 'fibra']]));
        $this->conectar($switch, $otro, 'Fibra monomodo');
        $this->conectar($switch, $otro, 'Fibra monomodo');

        $servicio = app(ServicioInfraestructura::class);
        $anexo = $servicio->crearEdificio($this->edificio->sede, ['nombre' => 'Anexo', 'codigo' => 'AX']);
        $remoto = $servicio->crearAmbiente($servicio->crearPiso($anexo, ['nombre' => 'Piso 1', 'nivel' => 1]), [
            'nombre' => 'Rack anexo', 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
        ]);
        $lejano = $this->registrarEn($remoto, $this->modeloDe('Switch', 'Cisco', 'C9300', [['Te1', 'fibra']]));
        $this->conectar($switch, $lejano, 'Fibra monomodo');

        $mapa = $this->getJson($this->url())->assertOk()->json('data');

        $this->assertCount(1, $mapa['troncales']);
        $this->assertSame([$this->sala->id, $this->oficina->id, 'fibra', 2], [
            $mapa['troncales'][0]['a'], $mapa['troncales'][0]['b'], $mapa['troncales'][0]['medio'], $mapa['troncales'][0]['cables'],
        ]);
        $this->assertSame($this->sala->id, $mapa['externos'][0]['ambiente_id']);
        $this->assertSame('Anexo / Piso 1 / Rack anexo', $mapa['externos'][0]['destino']['nombre']);

        $this->getJson('/api/topologia/edificios')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'nombre', 'sede_id', 'sede', 'pisos_count']]]);
    }

    public function test_fuera_de_su_ambito_ve_el_ambiente_sin_su_contenido(): void
    {
        $this->registrarEn($this->oficina, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]));
        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->sala->id));

        $mapa = $this->getJson($this->url())->assertOk()->json('data');

        $oficinas = collect($mapa['pisos'][1]['ambientes'])->firstWhere('nombre', 'Oficinas');
        $this->assertFalse($oficinas['visible']);
        $this->assertNull($oficinas['resumen']);
        $this->assertSame(0, $mapa['totales']['equipos']);
        $this->assertFalse($mapa['puede_gestionar']);
    }
}
