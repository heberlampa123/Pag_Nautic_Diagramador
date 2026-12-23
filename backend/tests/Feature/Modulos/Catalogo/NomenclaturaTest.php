<?php

namespace Tests\Feature\Modulos\Catalogo;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NomenclaturaTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/catalogo/nomenclatura';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class, CatalogoSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    private function conRol(string $rol, string $ambito = 'institucion', ?int $id = null): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create([
            'rol_id' => $this->rolId($rol), 'ambito_tipo' => $ambito, 'ambito_id' => $id,
        ]);

        return $usuario;
    }

    /** Central (CEN) › Edificio B › nivel 2 › Laboratorio 3 (criterio de RF-46). */
    private function laboratorio(?string $codigo = 'LAB3', int $nivel = 2): Ambiente
    {
        $servicio = app(ServicioInfraestructura::class);
        $edificio = Edificio::first()
            ?? $servicio->crearEdificio($servicio->crearSede(['nombre' => 'Central', 'codigo' => 'CEN']), ['nombre' => 'Edificio B', 'codigo' => 'B']);
        $piso = $servicio->crearPiso($edificio, ['nombre' => "Piso {$nivel}", 'nivel' => $nivel]);

        return $piso->ambientes()->create([
            'nombre' => 'Laboratorio Física', 'codigo' => $codigo, 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
        ]);
    }

    private function proponer(Ambiente $ambiente, string $tipo): TestResponse
    {
        return $this->getJson(self::URL.'/propuesta?'.http_build_query([
            'tipo_id' => TipoDispositivo::where('nombre', $tipo)->value('id'), 'ambiente_id' => $ambiente->id,
        ]));
    }

    /** Dispositivo con ese nombre, directo en la base. */
    private function dispositivo(Ambiente $ambiente, string $nombre): void
    {
        static $n = 0;
        $marca = DB::table('fabricantes')->where('nombre', 'Cisco')->value('id') ?? DB::table('fabricantes')->insertGetId(['nombre' => 'Cisco']);
        $modelo = DB::table('modelos_dispositivo')->where('nombre', 'X')->value('id') ?? DB::table('modelos_dispositivo')->insertGetId([
            'tipo_dispositivo_id' => TipoDispositivo::where('nombre', 'Switch')->value('id'), 'fabricante_id' => $marca, 'nombre' => 'X',
        ]);
        DB::table('dispositivos')->insert([
            'codigo_interno' => 'EQ-'.++$n, 'nombre' => $nombre, 'modelo_dispositivo_id' => $modelo, 'fabricante_id' => $marca, 'ambiente_id' => $ambiente->id,
        ]);
    }

    public function test_muestra_las_convenciones_predeterminadas_y_sus_variables(): void
    {
        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.objetivo', ['dispositivo', 'rack', 'cable'])
            ->assertJsonPath('data.0.patron', '{tipo}-{ambiente}-{n:2}')
            ->assertJsonPath('data.2.variables', ['sede', 'edificio', 'piso', 'ambiente', 'n'])
            ->assertJsonCount(6, 'variables');

        $this->crearTipoRoseta();
        $this->getJson(self::URL)->assertJsonPath('data.*.objetivo', ['dispositivo', 'punto_red', 'rack', 'cable']);
    }

    public function test_guarda_una_convencion_y_la_audita(): void
    {
        $this->putJson(self::URL.'/dispositivo', ['patron' => '{sede}-{tipo}-{n:3}'])
            ->assertOk()
            ->assertJsonPath('data.0.patron', '{sede}-{tipo}-{n:3}');
        $this->putJson(self::URL.'/dispositivo', ['patron' => '{tipo}{n}'])->assertOk();

        $this->assertSame(['{tipo}{n}'], ConvencionNombre::pluck('patron')->all());
        $this->assertSame(['creado', 'actualizado'], Auditoria::where('auditable_tipo', 'convencion_nombre')->orderBy('id')->pluck('evento')->all());
        $this->putJson(self::URL.'/impresora', ['patron' => '{n}'])->assertNotFound();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function patronesInvalidos(): array
    {
        return [
            'vacío' => ['dispositivo', '', 'Ingrese la convención.'],
            'sin correlativo' => ['dispositivo', '{tipo}-{edificio}', 'La convención lleva un número correlativo {n}, una sola vez.'],
            'dos correlativos' => ['dispositivo', '{n}-{n:2}', 'La convención lleva un número correlativo {n}, una sola vez.'],
            'demasiados dígitos' => ['dispositivo', '{n:7}', 'El número correlativo admite de 1 a 6 dígitos.'],
            'variable desconocida' => ['dispositivo', '{marca}-{n}', 'La variable «marca» no existe o no se aplica aquí.'],
            'tipo en un cable' => ['cable', '{tipo}-{n}', 'La variable «tipo» no existe o no se aplica aquí.'],
            'espacios' => ['dispositivo', '{tipo} {n}', 'Fuera de las variables use solo letras sin tilde, números, guion, punto, barra o guion bajo.'],
            'llave suelta' => ['dispositivo', '{tipo-{n}', 'Fuera de las variables use solo letras sin tilde, números, guion, punto, barra o guion bajo.'],
        ];
    }

    #[DataProvider('patronesInvalidos')]
    public function test_rechaza_una_convencion_invalida(string $objetivo, string $patron, string $mensaje): void
    {
        $this->putJson(self::URL."/{$objetivo}", ['patron' => $patron])->assertJsonValidationErrors(['patron' => $mensaje]);
        $this->assertSame(0, ConvencionNombre::count());
    }

    public function test_propone_el_nombre_segun_el_tipo_y_el_ambiente(): void
    {
        $laboratorio = $this->laboratorio();
        $this->crearTipoRoseta();

        $this->proponer($laboratorio, 'Switch')->assertOk()->assertExactJson(['data' => ['objetivo' => 'dispositivo', 'nombre' => 'SW-LAB3-01']]);
        $this->proponer($laboratorio, 'Punto de red (roseta)')->assertExactJson(['data' => ['objetivo' => 'punto_red', 'nombre' => 'B-2-LAB3-001']]);
        $this->proponer($laboratorio, 'Rack')->assertExactJson(['data' => ['objetivo' => 'rack', 'nombre' => 'RK-LAB3-01']]);
        $this->getJson(self::URL."/propuesta?objetivo=cable&ambiente_id={$laboratorio->id}")
            ->assertOk()->assertExactJson(['data' => ['objetivo' => 'cable', 'nombre' => 'C-B-0001']]);
    }

    public function test_el_numero_sigue_al_mayor_usado_y_el_nombre_no_se_repite(): void
    {
        $laboratorio = $this->laboratorio();
        foreach (['SW-LAB3-01', 'sw-lab3-07', 'SW-LAB3-XX', 'SW-LAB30-50', 'RT-LAB3-20'] as $nombre) {
            $this->dispositivo($laboratorio, $nombre);
        }

        $this->proponer($laboratorio, 'Switch')->assertJsonPath('data.nombre', 'SW-LAB3-08');

        $this->dispositivo($laboratorio, 'SW-LAB3-99');
        $this->proponer($laboratorio, 'Switch')->assertJsonPath('data.nombre', 'SW-LAB3-100');
    }

    public function test_las_etiquetas_de_cable_siguen_a_las_de_las_conexiones(): void
    {
        $laboratorio = $this->laboratorio();
        $tipoCable = DB::table('tipos_cable')->insertGetId(['nombre' => 'UTP', 'medio' => 'cobre']);
        DB::table('conexiones')->insert(['tipo_cable_id' => $tipoCable, 'etiqueta' => 'C-B-0014']);

        $this->getJson(self::URL."/propuesta?objetivo=cable&ambiente_id={$laboratorio->id}")->assertJsonPath('data.nombre', 'C-B-0015');
    }

    public function test_sin_codigo_ni_prefijo_usa_los_nombres_sin_tildes_ni_espacios(): void
    {
        TipoDispositivo::where('nombre', 'Switch')->update(['nombre' => 'Óptico', 'prefijo_nombre' => null]);
        $this->putJson(self::URL.'/dispositivo', ['patron' => '{tipo}/{piso}/{ambiente}/{n}'])->assertOk();

        $this->proponer($this->laboratorio(null, -1), 'Óptico')->assertJsonPath('data.nombre', 'OPT/S1/LABFIS/1');
    }

    public function test_abrevia_el_nombre_del_ambiente_sin_codigo(): void
    {
        $ambiente = $this->laboratorio(null);
        $esperados = [
            'Laboratorio 1' => 'LAB1', 'LABORATORIO 1' => 'LAB1', 'Laboratorio de Computación 2' => 'LABCOM2', 'Aula 101' => 'AULA101',
            'Sala de Docentes' => 'SALADOC', 'Centro de Procesamiento de Datos' => 'CPD', 'CPD' => 'CPD', 'Oficina UTIC' => 'OFIUTIC',
            'Dirección' => 'DIREC', 'Cuarto de telecomunicaciones' => 'CUATEL', 'Pasillo principal' => 'PASPRI',
        ];
        foreach ($esperados as $nombre => $corto) {
            $ambiente->update(['nombre' => $nombre]);
            $this->proponer($ambiente, 'PC de escritorio')->assertJsonPath('data.nombre', "PC-{$corto}-01");
        }
    }

    public function test_rechaza_un_nombre_propuesto_demasiado_largo(): void
    {
        $this->putJson(self::URL.'/cable', ['patron' => str_repeat('A', 50).'{n}'])->assertOk();

        $this->getJson(self::URL."/propuesta?objetivo=cable&ambiente_id={$this->laboratorio()->id}")
            ->assertJsonValidationErrors(['nombre' => 'El nombre propuesto supera los 50 caracteres: acorte los códigos o la convención.']);
    }

    public function test_valida_los_datos_de_la_propuesta(): void
    {
        $this->getJson(self::URL.'/propuesta')->assertJsonValidationErrors(['tipo_id' => 'Elija el tipo.', 'ambiente_id' => 'Elija el ambiente.']);
        $this->getJson(self::URL.'/propuesta?tipo_id=9999&ambiente_id=9999')
            ->assertJsonValidationErrors(['tipo_id' => 'El tipo no existe.', 'ambiente_id' => 'El ambiente no existe.']);
    }

    public function test_solo_el_administrador_cambia_las_convenciones_y_se_propone_solo_en_ambientes_visibles(): void
    {
        $laboratorio = $this->laboratorio();
        $this->actingAs($this->conRol('Encargado de red'));
        $this->getJson(self::URL)->assertOk();
        $this->putJson(self::URL.'/dispositivo', [])->assertForbidden();
        $this->proponer($laboratorio, 'Switch')->assertOk();

        $otro = $this->laboratorio('LAB4', 3);
        $this->actingAs($this->conRol('Consulta', 'ambiente', $otro->id));
        $this->proponer($otro, 'Switch')->assertOk();
        $this->proponer($laboratorio, 'Switch')->assertForbidden();

        $this->actingAs(Usuario::factory()->create()); // sin roles
        $this->getJson(self::URL)->assertForbidden();
        $this->proponer($laboratorio, 'Switch')->assertForbidden();
    }
}
