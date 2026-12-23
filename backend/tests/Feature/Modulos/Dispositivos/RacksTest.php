<?php

namespace Tests\Feature\Modulos\Dispositivos;

use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RacksTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/dispositivos';

    private Ambiente $sala;

    private Dispositivo $rack;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class, CatalogoSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala de servidores', 1);
        $this->rack = $this->registrar('Rack', null, ['nombre' => 'RK-B-SS-01', 'capacidad_rack_u' => 42]);
    }

    private function conRol(string $rol, string $ambito = 'institucion', ?int $id = null): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create([
            'rol_id' => $this->rolId($rol), 'ambito_tipo' => $ambito, 'ambito_id' => $id,
        ]);

        return $usuario;
    }

    private function ambiente(string $nombre, int $nivel): Ambiente
    {
        $servicio = app(ServicioInfraestructura::class);
        $edificio = Edificio::first()
            ?? $servicio->crearEdificio($servicio->crearSede(['nombre' => 'Central', 'codigo' => 'CEN']), ['nombre' => 'Edificio B', 'codigo' => 'B']);

        return $servicio->crearPiso($edificio, ['nombre' => "Piso {$nivel}", 'nivel' => $nivel])->ambientes()->create([
            'nombre' => $nombre, 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
        ]);
    }

    /** Modelo del tipo con la altura dada (null: el modelo no la indica). */
    private function modelo(string $tipo, ?int $unidades): ModeloDispositivo
    {
        return ModeloDispositivo::create([
            'tipo_dispositivo_id' => TipoDispositivo::where('nombre', $tipo)->value('id'),
            'fabricante_id' => Fabricante::firstOrCreate(['nombre' => 'Genérica'])->id,
            'nombre' => "{$tipo} ".($unidades ?? 'sin altura').' '.ModeloDispositivo::count(),
            'unidades_rack' => $unidades,
        ]);
    }

    private function datos(string $tipo, ?int $unidades, array $cambios = []): array
    {
        static $n = 0;

        return array_merge([
            'modelo_dispositivo_id' => $this->modelo($tipo, $unidades)->id,
            'ambiente_id' => $this->sala->id,
            'estado' => 'en_uso',
            'nombre' => 'EQ-PRUEBA-'.++$n,
        ], $cambios);
    }

    private function registrar(string $tipo, ?int $unidades, array $cambios = []): Dispositivo
    {
        return Dispositivo::findOrFail($this->postJson(self::URL, $this->datos($tipo, $unidades, $cambios))->assertCreated()->json('data.id'));
    }

    private function montar(Dispositivo $dispositivo, array $datos)
    {
        return $this->putJson(self::URL."/{$dispositivo->id}/montaje", $datos + ['motivo' => 'Ordenar el rack']);
    }

    public function test_un_rack_se_registra_con_su_capacidad_y_solo_los_racks_la_tienen(): void
    {
        $this->getJson(self::URL."/{$this->rack->id}")
            ->assertJsonPath('data.capacidad_rack_u', 42)
            ->assertJsonPath('data.ocupacion', ['u_libres' => 42, 'equipos' => []]);

        $this->postJson(self::URL, $this->datos('Gabinete', null))
            ->assertJsonValidationErrors(['capacidad_rack_u' => 'Ingrese la capacidad en U.']);
        $this->postJson(self::URL, $this->datos('Gabinete', null, ['capacidad_rack_u' => 61]))
            ->assertJsonValidationErrors(['capacidad_rack_u' => 'La capacidad va de 1 a 60 U.']);
        $this->postJson(self::URL, $this->datos('Switch', 1, ['capacidad_rack_u' => 10]))
            ->assertJsonValidationErrors(['capacidad_rack_u' => 'Solo los racks y gabinetes tienen capacidad.']);
    }

    public function test_al_registrar_se_monta_con_la_altura_del_modelo_y_el_rack_muestra_lo_ocupado(): void
    {
        $servidor = $this->registrar('Servidor', 2, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 10, 'unidades_rack' => 5]);

        $this->getJson(self::URL."/{$servidor->id}")
            ->assertJsonPath('data.montaje', [
                'rack' => ['id' => $this->rack->id, 'nombre' => 'RK-B-SS-01'], 'posicion' => 10, 'unidades' => 2, 'texto' => 'U10–U11',
            ]);
        $this->getJson(self::URL."/{$this->rack->id}")
            ->assertJsonPath('data.ocupacion.u_libres', 40)
            ->assertJsonPath('data.ocupacion.equipos.0.id', $servidor->id)
            ->assertJsonPath('data.ocupacion.equipos.0.posicion', 10);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $servidor->id, 'tipo_evento' => 'alta']);
        $this->assertSame(['id' => $this->rack->id, 'nombre' => 'RK-B-SS-01', 'posicion' => 10, 'unidades' => 2], $servidor->eventos()->value('datos')['rack']);
    }

    public static function montajesInvalidos(): array
    {
        return [
            'no cabe' => [['posicion_rack_u' => 41], 'posicion_rack_u', 'No cabe: el rack tiene 42 U y el equipo llegaría a la U43.'],
            'se superpone' => [['posicion_rack_u' => 11], 'posicion_rack_u', 'Se superpone con {codigo} (SW-OCUPA), que ocupa U10–U11.'],
            'sin posición' => [['posicion_rack_u' => null], 'posicion_rack_u', 'Elija la posición U.'],
        ];
    }

    #[DataProvider('montajesInvalidos')]
    public function test_rechaza_una_posicion_que_no_cabe_o_esta_ocupada(array $cambio, string $campo, string $mensaje): void
    {
        $ocupa = $this->registrar('Switch', 2, ['nombre' => 'SW-OCUPA', 'rack_id' => $this->rack->id, 'posicion_rack_u' => 10]);

        $this->postJson(self::URL, $this->datos('Servidor', 3, ['rack_id' => $this->rack->id] + $cambio))
            ->assertJsonValidationErrors([$campo => str_replace('{codigo}', $ocupa->codigo_interno, $mensaje)]);
        $this->assertSame(1, Dispositivo::whereNotNull('rack_id')->count());
    }

    public function test_solo_se_monta_en_un_rack_vigente_de_su_ambiente_y_un_rack_no_va_dentro_de_otro(): void
    {
        $otraSala = $this->ambiente('Cuarto de telecomunicaciones', 2);
        $rackLejano = $this->registrar('Rack', null, ['ambiente_id' => $otraSala->id, 'capacidad_rack_u' => 12]);
        $switch = $this->registrar('Switch', 1);

        $this->postJson(self::URL, $this->datos('Switch', 1, ['rack_id' => $rackLejano->id, 'posicion_rack_u' => 1]))
            ->assertJsonValidationErrors(['rack_id' => 'El rack está en otro ambiente: el equipo toma la ubicación del rack.']);
        $this->postJson(self::URL, $this->datos('Switch', 1, ['rack_id' => $switch->id, 'posicion_rack_u' => 1]))
            ->assertJsonValidationErrors(['rack_id' => 'Elija un rack o gabinete.']);
        $this->postJson(self::URL, $this->datos('Gabinete', null, ['capacidad_rack_u' => 6, 'rack_id' => $this->rack->id, 'posicion_rack_u' => 1]))
            ->assertJsonValidationErrors(['rack_id' => 'Un rack no se monta dentro de otro.']);

        $this->rack->forceFill(['estado' => Dispositivo::DADO_DE_BAJA])->save();
        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 1])
            ->assertJsonValidationErrors(['rack_id' => 'El rack está dado de baja.']);
    }

    public function test_sin_altura_en_el_modelo_la_indica_el_tecnico(): void
    {
        $this->postJson(self::URL, $this->datos('Patch panel', null, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 40]))
            ->assertJsonValidationErrors(['unidades_rack' => 'Indique cuántas U ocupa: su modelo no lo dice.']);

        $panel = $this->registrar('Patch panel', null, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 40, 'unidades_rack' => 2]);
        $this->assertSame(2, $panel->unidades_rack);
    }

    public function test_monta_mueve_y_desmonta_con_motivo_y_evento(): void
    {
        $switch = $this->registrar('Switch', 1);

        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 5, 'motivo' => ''])
            ->assertJsonValidationErrors(['motivo' => 'Indique el motivo.']);
        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 5])
            ->assertOk()
            ->assertJsonPath('data.montaje.texto', 'U5');
        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 6])->assertJsonPath('data.montaje.posicion', 6);
        // Repetir la misma posición no es un cambio.
        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 6])->assertOk();
        $this->montar($switch, ['rack_id' => null])->assertOk()->assertJsonPath('data.montaje', null);

        $eventos = $switch->eventos()->where('tipo_evento', 'cambio_ubicacion')->orderBy('id')->get();
        $this->assertCount(3, $eventos);
        $this->assertSame('Ordenar el rack', $eventos[0]->motivo);
        $this->assertSame($this->sala->id, $eventos[0]->ambiente_destino_id);
        $this->assertNull($eventos[0]->datos['rack_anterior']);
        $this->assertSame(['id' => $this->rack->id, 'nombre' => 'RK-B-SS-01', 'posicion' => 5, 'unidades' => 1], $eventos[1]->datos['rack_anterior']);
        $this->assertSame(6, $eventos[1]->datos['rack_nuevo']['posicion']);
        $this->assertNull($eventos[2]->datos['rack_nuevo']);
        $this->assertDatabaseHas('dispositivos', ['id' => $switch->id, 'rack_id' => null, 'posicion_rack_u' => null, 'unidades_rack' => null]);
    }

    public function test_al_mover_no_choca_consigo_mismo(): void
    {
        $servidor = $this->registrar('Servidor', 2, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 10]);

        $this->montar($servidor, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 11])->assertOk()->assertJsonPath('data.montaje.texto', 'U11–U12');
    }

    public function test_la_capacidad_no_baja_de_la_u_mas_alta_ocupada(): void
    {
        $this->registrar('Servidor', 2, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 20]);
        $editar = fn (int $capacidad) => $this->putJson(self::URL."/{$this->rack->id}", [
            'version' => $this->rack->fresh()->version_bloqueo, 'nombre' => 'RK-B-SS-01', 'capacidad_rack_u' => $capacidad,
        ]);

        $editar(20)->assertJsonValidationErrors(['capacidad_rack_u' => 'Hay equipos montados hasta la U21: la capacidad no puede ser menor.']);
        $editar(21)->assertOk()->assertJsonPath('data.capacidad_rack_u', 21)->assertJsonPath('data.ocupacion.u_libres', 19);
    }

    public function test_solo_monta_quien_opera_dispositivos_en_ese_ambito(): void
    {
        $switch = $this->registrar('Switch', 1);
        $otra = $this->ambiente('Oficina 1', 3);

        $this->actingAs($this->conRol('Encargado de red', 'ambiente', $otra->id));
        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 1])->assertForbidden();

        $this->actingAs($this->conRol('Encargado de red', 'ambiente', $this->sala->id));
        $this->montar($switch, ['rack_id' => $this->rack->id, 'posicion_rack_u' => 1])->assertOk();
    }

    public function test_filtra_los_racks_de_un_ambiente(): void
    {
        $this->registrar('Switch', 1);
        $this->registrar('Rack', null, ['ambiente_id' => $this->ambiente('Oficina 2', 4)->id, 'capacidad_rack_u' => 12]);

        $this->getJson(self::URL."?es_rack=1&ambiente_id={$this->sala->id}")
            ->assertJsonPath('data.*.id', [$this->rack->id]);
    }
}
