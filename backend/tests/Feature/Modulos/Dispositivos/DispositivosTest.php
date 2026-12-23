<?php

namespace Tests\Feature\Modulos\Dispositivos;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DispositivosTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/dispositivos';

    private Usuario $admin;

    private Ambiente $laboratorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class, CatalogoSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->actingAs($this->admin = $this->conRol('Administrador del sistema'));
        $this->laboratorio = $this->ambiente('Laboratorio 3', 2);
    }

    private function conRol(string $rol, string $ambito = 'institucion', ?int $id = null): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create([
            'rol_id' => $this->rolId($rol), 'ambito_tipo' => $ambito, 'ambito_id' => $id,
        ]);

        return $usuario;
    }

    /** Rol de registro en un ámbito acotado: en la institución solo el administrador registra equipos. */
    private function conRegistro(string $ambito, ?int $id): Usuario
    {
        $rol = Rol::firstOrCreate(['nombre' => 'Registro de equipos (prueba)'], ['descripcion' => 'Prueba', 'es_sistema' => false]);
        $rol->permisos()->sync(Permiso::whereIn('codigo', ['dispositivos.gestionar', 'consultas.ver', 'consultas.institucion'])->pluck('id'));
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => $ambito, 'ambito_id' => $id]);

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

    private function modelo(string $tipo = 'Switch', string $marca = 'Cisco', string $nombre = 'Catalyst 2960'): ModeloDispositivo
    {
        $tipo = TipoDispositivo::where('nombre', $tipo)->firstOrFail();
        $modelo = ModeloDispositivo::create([
            'tipo_dispositivo_id' => $tipo->id, 'fabricante_id' => Fabricante::firstOrCreate(['nombre' => $marca])->id, 'nombre' => $nombre,
        ]);
        $modelo->puertos()->createMany([
            ['nombre' => 'P1', 'posicion' => 1, 'medio' => 'cobre', 'tiene_caras' => $tipo->es_pasivo],
            ['nombre' => 'P2', 'posicion' => 2, 'medio' => 'fibra', 'tiene_caras' => $tipo->es_pasivo],
            ['nombre' => 'CON', 'posicion' => 3, 'medio' => 'consola', 'tiene_caras' => $tipo->es_pasivo],
        ]);

        return $modelo;
    }

    private function custodio(bool $activo = true): Custodio
    {
        $custodio = Custodio::create([
            'unidad_organizacional_id' => UnidadOrganizacional::firstOrCreate(['nombre' => 'UTIC'])->id, 'nombre_completo' => 'Ana Quispe',
        ]);
        $custodio->forceFill(['activo' => $activo])->save();

        return $custodio;
    }

    private function datos(ModeloDispositivo $modelo, array $cambios = []): array
    {
        return array_merge([
            'modelo_dispositivo_id' => $modelo->id,
            'ambiente_id' => $this->laboratorio->id,
            'estado' => 'en_uso',
            'nombre' => 'SW-B-LAB3-01',
        ], $cambios);
    }

    private function registrar(ModeloDispositivo $modelo, array $cambios = []): Dispositivo
    {
        return Dispositivo::findOrFail($this->postJson(self::URL, $this->datos($modelo, $cambios))->assertCreated()->json('data.id'));
    }

    public function test_registra_un_dispositivo_con_codigo_interno_interfaces_y_evento_de_alta(): void
    {
        $custodio = $this->custodio();
        $respuesta = $this->postJson(self::URL, $this->datos($this->modelo(), [
            'codigo_patrimonial' => 'UPEA-AF-00125', 'numero_serie' => 'FOC123', 'direccion_mac' => 'AABB.CCDD.EEFF',
            'custodio_id' => $custodio->id, 'nombre_stack' => 'STACK-1', 'codigo_interno' => 'EQ-9999',
            'fecha_adquisicion' => '2025-01-10', 'proveedor' => 'Proveedor SRL', 'garantia_hasta' => '2028-01-10',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.marca.nombre', 'Cisco')
            ->assertJsonPath('data.direccion_mac', 'AA:BB:CC:DD:EE:FF')
            ->assertJsonPath('data.ubicacion.nombre', 'Central / Edificio B / Piso 2 / Laboratorio 3')
            ->assertJsonPath('data.custodio.nombre_completo', 'Ana Quispe')
            ->assertJsonPath('data.garantia_hasta', '2028-01-10')
            ->assertJsonPath('data.pendiente_codigo', false)
            ->assertJsonPath('data.interfaces.*.nombre', ['P1', 'P2', 'CON'])
            ->assertJsonPath('data.interfaces.1.medio', 'fibra')
            ->assertJsonPath('data.interfaces.0.habilitada', true);

        $dispositivo = Dispositivo::findOrFail($respuesta->json('data.id'));
        $this->assertSame('EQ-'.str_pad((string) $dispositivo->id, 4, '0', STR_PAD_LEFT), $dispositivo->codigo_interno);
        $this->assertSame($this->admin->id, $dispositivo->creado_por);
        $this->assertDatabaseHas('eventos_dispositivo', [
            'dispositivo_id' => $dispositivo->id, 'tipo_evento' => 'alta', 'ambiente_destino_id' => $this->laboratorio->id,
            'estado_nuevo' => 'en_uso', 'custodio_nuevo_id' => $custodio->id, 'realizado_por' => $this->admin->id,
        ]);
        $this->assertSame(1, Auditoria::where('auditable_tipo', 'dispositivo')->where('evento', 'creado')->count());
    }

    public function test_sin_codigo_patrimonial_queda_pendiente_salvo_los_elementos_pasivos(): void
    {
        $this->registrar($this->modelo());
        $this->crearTipoRoseta();
        $roseta = $this->registrar($this->modelo('Punto de red (roseta)', 'Panduit', 'Roseta doble'), ['nombre' => 'B-2-LAB3-001']);

        $this->getJson(self::URL)->assertJsonPath('data.*.pendiente_codigo', [false, true]);
        $this->getJson(self::URL.'?pendientes=1')->assertJsonPath('data.*.nombre', ['SW-B-LAB3-01']);
        $this->assertTrue($roseta->interfaces->every->tiene_caras);
    }

    /** @return array<string, array{0: string, 1: array<string, string>, 2: array<string, string>}> */
    public static function duplicados(): array
    {
        return [
            'nombre' => ['nombre', ['nombre' => 'sw-b-lab3-01'], 'El nombre ya lo tiene'],
            'código patrimonial' => ['codigo_patrimonial', ['codigo_patrimonial' => 'AF-1'], 'El código patrimonial ya lo tiene'],
            'serie de la misma marca' => ['numero_serie', ['numero_serie' => 's1'], 'El número de serie ya lo tiene'],
            'MAC' => ['direccion_mac', ['direccion_mac' => 'AA-BB-CC-DD-EE-01'], 'La MAC ya lo tiene'],
        ];
    }

    #[DataProvider('duplicados')]
    public function test_rechaza_un_dato_repetido_e_indica_quien_lo_tiene(string $campo, array $cambio, string $mensaje): void
    {
        $modelo = $this->modelo();
        $otro = $this->registrar($modelo, ['codigo_patrimonial' => 'AF-1', 'numero_serie' => 'S1', 'direccion_mac' => 'aa:bb:cc:dd:ee:01']);

        $this->postJson(self::URL, $this->datos($modelo, $cambio + ['nombre' => 'SW-2']))
            ->assertJsonValidationErrors([$campo => "{$mensaje} {$otro->codigo_interno} (SW-B-LAB3-01)."])
            ->assertJsonCount(1, 'errors');
        $this->assertSame(1, Dispositivo::count());
    }

    public function test_la_misma_serie_se_admite_en_otra_marca(): void
    {
        $this->registrar($this->modelo(), ['numero_serie' => 'S1']);
        $this->registrar($this->modelo('Switch', 'HP', 'ProCurve'), ['nombre' => 'SW-2', 'numero_serie' => 'S1']);

        $this->assertSame(2, Dispositivo::where('numero_serie', 'S1')->count());
    }

    public function test_valida_los_datos_del_registro(): void
    {
        // Sin ambiente queda por ubicar: solo el modelo es obligatorio.
        $this->postJson(self::URL)
            ->assertJsonValidationErrors(['modelo_dispositivo_id' => 'Elija el modelo.'])
            ->assertJsonMissingValidationErrors(['ambiente_id', 'estado', 'nombre']);

        $baja = $this->ambiente('Depósito', 3);
        $baja->darDeBaja();
        $this->postJson(self::URL, $this->datos($this->modelo(), [
            'ambiente_id' => $baja->id, 'estado' => 'dado_de_baja', 'custodio_id' => $this->custodio(false)->id, 'direccion_mac' => 'AA:BB',
            'fecha_adquisicion' => now()->addWeek()->toDateString(), 'garantia_hasta' => now()->toDateString(),
        ]))->assertJsonValidationErrors([
            'ambiente_id' => 'El ambiente no existe o está dado de baja.',
            'estado' => 'Estado no válido.',
            'custodio_id' => 'El custodio no existe o está inactivo.',
            'direccion_mac' => 'Ingrese una MAC válida, por ejemplo AA:BB:CC:DD:EE:FF.',
            'fecha_adquisicion' => 'La fecha de adquisición no puede ser futura.',
            'garantia_hasta' => 'La garantía no puede vencer antes de la adquisición.',
        ]);
    }

    public function test_exige_y_valida_los_atributos_tecnicos_del_tipo(): void
    {
        $tipo = TipoDispositivo::where('nombre', 'Switch')->firstOrFail();
        $tipo->atributos()->createMany([
            ['clave' => 'capa', 'etiqueta' => 'Capa', 'tipo_dato' => 'lista', 'obligatorio' => true, 'opciones' => ['2', '3']],
            ['clave' => 'poe', 'etiqueta' => 'PoE', 'tipo_dato' => 'booleano', 'obligatorio' => false],
            ['clave' => 'ram', 'etiqueta' => 'RAM', 'tipo_dato' => 'entero', 'obligatorio' => false],
        ]);
        $modelo = $this->modelo();

        $this->postJson(self::URL, $this->datos($modelo))->assertJsonValidationErrors(['atributos.capa' => 'Ingrese «Capa»: es obligatorio.']);
        $this->postJson(self::URL, $this->datos($modelo, ['atributos' => ['capa' => '4', 'ram' => 'x', 'poe' => 'x']]))->assertJsonValidationErrors([
            'atributos.capa' => 'Elija una opción de la lista.', 'atributos.ram' => 'Ingrese un número entero.', 'atributos.poe' => 'Elija sí o no.',
        ]);

        $dispositivo = $this->registrar($modelo, ['atributos' => ['capa' => '3', 'poe' => false, 'ram' => null, 'otro' => 'x']]);
        $this->assertEquals(['capa' => '3', 'poe' => false], $dispositivo->atributos);
        $this->getJson(self::URL."/{$dispositivo->id}")->assertJsonPath('data.atributos.*.valor', ['3', false, null]);
    }

    public function test_edita_los_datos_propios_sin_cambiar_modelo_ubicacion_estado_ni_custodio(): void
    {
        $dispositivo = $this->registrar($this->modelo(), ['proveedor' => 'X', 'numero_serie' => 'S1']);
        $otro = $this->ambiente('Otro', 3);

        $this->putJson(self::URL."/{$dispositivo->id}", [
            'version' => 0, 'nombre' => 'SW-NUEVO', 'numero_serie' => 'S1', 'codigo_patrimonial' => 'AF-9',
            'ambiente_id' => $otro->id, 'estado' => 'averiado', 'custodio_id' => $this->custodio()->id, 'codigo_interno' => 'EQ-X',
        ])->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.proveedor', null);

        $nuevo = $dispositivo->fresh();
        $this->assertSame(['SW-NUEVO', 'AF-9', 'en_uso', $this->laboratorio->id, null, $dispositivo->codigo_interno], [
            $nuevo->nombre, $nuevo->codigo_patrimonial, $nuevo->estado, $nuevo->ambiente_id, $nuevo->custodio_id, $nuevo->codigo_interno,
        ]);
        $this->assertEqualsCanonicalizing(
            ['nombre', 'codigo_patrimonial', 'proveedor'],
            array_keys(Auditoria::where('auditable_tipo', 'dispositivo')->where('evento', 'actualizado')->sole()->valores_nuevos),
        );
    }

    public function test_avisa_si_otro_usuario_lo_modifico_mientras_se_editaba(): void
    {
        $dispositivo = $this->registrar($this->modelo());
        $this->putJson(self::URL."/{$dispositivo->id}", ['version' => 0, 'nombre' => 'SW-A'])->assertOk();

        $this->putJson(self::URL."/{$dispositivo->id}", ['version' => 0, 'nombre' => 'SW-B'])
            ->assertConflict()
            ->assertJsonPath('message', 'Otro usuario modificó este dispositivo mientras lo editaba. Cargue la versión actual y repita sus cambios.');
        $this->assertSame('SW-A', $dispositivo->fresh()->nombre);
    }

    public function test_guardar_sin_cambios_no_aumenta_la_version_ni_se_audita(): void
    {
        TipoDispositivo::where('nombre', 'Switch')->firstOrFail()->atributos()->createMany([
            ['clave' => 'largo_mayor', 'etiqueta' => 'A', 'tipo_dato' => 'texto'],
            ['clave' => 'b', 'etiqueta' => 'B', 'tipo_dato' => 'texto'],
        ]);
        $atributos = ['largo_mayor' => 'x', 'b' => 'y'];
        $dispositivo = $this->registrar($this->modelo(), ['atributos' => $atributos]);

        $this->putJson(self::URL."/{$dispositivo->id}", ['version' => 0, 'nombre' => 'SW-B-LAB3-01', 'atributos' => $atributos])
            ->assertOk()->assertJsonPath('data.version', 0);
        $this->assertSame(0, Auditoria::where('auditable_tipo', 'dispositivo')->where('evento', 'actualizado')->count());
    }

    public function test_ajusta_un_puerto(): void
    {
        $dispositivo = $this->registrar($this->modelo());
        [$cobre, $fibra, $consola] = $dispositivo->interfaces->all();
        $url = self::URL."/{$dispositivo->id}/interfaces";

        $this->putJson("{$url}/{$fibra->id}", ['transceptor' => 'SFP 1000BASE-LX', 'habilitada' => true])
            ->assertOk()->assertJsonPath('data.transceptor', 'SFP 1000BASE-LX');
        $this->putJson("{$url}/{$cobre->id}", ['habilitada' => false])->assertOk()->assertJsonPath('data.habilitada', false);
        $this->putJson("{$url}/{$consola->id}", ['transceptor' => 'SFP', 'habilitada' => true])
            ->assertJsonValidationErrors(['transceptor' => 'Este puerto no lleva transceptor.']);

        $otro = $this->registrar($this->modelo('Router', 'HP', 'MSR'), ['nombre' => 'RT-1']);
        $this->putJson("{$url}/{$otro->interfaces->first()->id}", ['habilitada' => false])->assertNotFound();
        $this->assertSame(2, Auditoria::where('auditable_tipo', 'interfaz')->where('evento', 'actualizado')->count());
    }

    public function test_un_dispositivo_dado_de_baja_no_se_modifica(): void
    {
        $dispositivo = $this->registrar($this->modelo());
        $dispositivo->forceFill(['estado' => 'dado_de_baja'])->save();
        $mensaje = ['dispositivo' => 'El dispositivo está dado de baja y no se modifica.'];

        $this->putJson(self::URL."/{$dispositivo->id}", ['version' => 0, 'nombre' => 'X'])->assertJsonValidationErrors($mensaje);
        $this->putJson(self::URL."/{$dispositivo->id}/interfaces/{$dispositivo->interfaces->first()->id}", ['habilitada' => false])->assertJsonValidationErrors($mensaje);
        $this->getJson(self::URL."/{$dispositivo->id}")->assertJsonPath('data.puede_editar', false);
    }

    public function test_busca_y_filtra(): void
    {
        $this->registrar($this->modelo(), ['numero_serie' => 'FOC77', 'direccion_mac' => 'aa:bb:cc:dd:ee:01']);
        $this->registrar($this->modelo('Router', 'HP', 'MSR'), ['nombre' => 'RT-1', 'estado' => 'averiado', 'ambiente_id' => $this->ambiente('Otro', 3)->id]);
        $router = TipoDispositivo::where('nombre', 'Router')->value('id');

        foreach ([
            'buscar=foc77' => ['SW-B-LAB3-01'], 'buscar=CC-DD-EE' => ['SW-B-LAB3-01'], 'buscar=rt-' => ['RT-1'],
            'buscar=EQ-' => ['RT-1', 'SW-B-LAB3-01'], 'buscar=zzz' => [], 'buscar=hp' => ['RT-1'], 'buscar=msr' => ['RT-1'], "tipo_id={$router}" => ['RT-1'], 'estado=averiado' => ['RT-1'],
            "ambiente_id={$this->laboratorio->id}" => ['SW-B-LAB3-01'],
        ] as $filtro => $nombres) {
            $this->getJson(self::URL."?{$filtro}")->assertOk()->assertJsonPath('data.*.nombre', $nombres);
        }
    }

    public function test_solo_el_administrador_registra_y_los_tecnicos_trasladan(): void
    {
        $modelo = $this->modelo();
        $equipo = $this->registrar($modelo);
        $destino = $this->ambiente('Oficina 2', 3);

        foreach (['Encargado de red', self::OPERADOR] as $rol) {
            $this->actingAs($this->conRol($rol));
            $this->postJson(self::URL, $this->datos($modelo, ['nombre' => 'SW-NUEVO']))->assertForbidden();
            $this->putJson(self::URL."/{$equipo->id}", [])->assertForbidden();
        }

        $this->putJson(self::URL."/{$equipo->id}/ubicacion", ['ambiente_id' => $destino->id, 'motivo' => 'Reubicación'])
            ->assertOk()
            ->assertJsonPath('data.ubicacion.ambiente_id', $destino->id);
    }

    public function test_se_registra_y_edita_solo_en_el_ambito_del_tecnico(): void
    {
        $modelo = $this->modelo();
        $otro = $this->ambiente('Otro', 3);
        $fuera = $this->registrar($modelo, ['nombre' => 'SW-FUERA', 'ambiente_id' => $otro->id]);
        $this->actingAs($this->conRegistro('piso', $this->laboratorio->piso_id));

        $dentro = $this->registrar($modelo);
        $this->postJson(self::URL, $this->datos($modelo, ['nombre' => 'SW-3', 'ambiente_id' => $otro->id]))->assertForbidden();
        $this->getJson(self::URL."/{$dentro->id}")->assertJsonPath('data.puede_editar', true);
        $this->getJson(self::URL."/{$fuera->id}")->assertOk()->assertJsonPath('data.puede_editar', false);
        $this->putJson(self::URL."/{$fuera->id}", [])->assertForbidden();
        $this->putJson(self::URL."/{$fuera->id}/interfaces/{$fuera->interfaces->first()->id}", [])->assertForbidden();
        $this->getJson("/api/infraestructura/ambientes/{$otro->id}")->assertJsonPath('data.puede_registrar', false);
        $this->getJson("/api/infraestructura/ambientes/{$this->laboratorio->id}")->assertJsonPath('data.puede_registrar', true);
    }

    public function test_consulta_ve_solo_su_ambito_y_sin_custodios(): void
    {
        $modelo = $this->modelo();
        $otro = $this->registrar($modelo, ['nombre' => 'SW-FUERA', 'ambiente_id' => $this->ambiente('Otro', 3)->id]);
        $dispositivo = $this->registrar($modelo, ['custodio_id' => $this->custodio()->id]);

        $this->actingAs($this->conRol('Consulta', 'ambiente', $this->laboratorio->id));
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.nombre', ['SW-B-LAB3-01'])->assertJsonMissingPath('data.0.custodio');
        $this->getJson(self::URL."/{$dispositivo->id}")->assertOk()->assertJsonMissingPath('data.custodio');
        $this->getJson(self::URL."/{$otro->id}")->assertForbidden();
        $this->postJson(self::URL, [])->assertForbidden();

        $this->actingAs(Usuario::factory()->create()); // sin roles
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_no_se_da_de_baja_un_ambiente_ni_un_piso_con_dispositivos(): void
    {
        $area = $this->laboratorio->piso->ambientes()->where('es_area_comun', true)->sole();
        $dispositivo = $this->registrar($this->modelo());
        $baja = "/api/infraestructura/ambientes/{$this->laboratorio->id}/baja";
        $mensaje = ['lugar' => 'Tiene dispositivos: reubíquelos primero.'];
        $this->postJson($baja)->assertJsonValidationErrors($mensaje);

        $dispositivo->forceFill(['ambiente_id' => $area->id])->save();
        $this->postJson($baja)->assertOk();
        $piso = "/api/infraestructura/pisos/{$this->laboratorio->piso_id}/baja";
        $this->postJson($piso)->assertJsonValidationErrors($mensaje);

        $dispositivo->forceFill(['estado' => 'dado_de_baja'])->save();
        $this->postJson($piso)->assertOk();
    }
}
