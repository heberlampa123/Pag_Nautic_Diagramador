<?php

namespace Tests\Feature\Modulos\Catalogo;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\PlantillaPuerto;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogoModelosTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/catalogo';

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class, CatalogoSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->actingAs($this->admin = $this->conRol('Administrador del sistema'));
    }

    private function conRol(string $rol): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $this->rolId($rol), 'ambito_tipo' => 'institucion']);

        return $usuario;
    }

    private function marca(string $nombre = 'Cisco'): int
    {
        return $this->postJson(self::URL.'/marcas', ['nombre' => $nombre])->assertCreated()->json('data.id');
    }

    private function tipo(string $nombre): int
    {
        return TipoDispositivo::where('nombre', $nombre)->value('id');
    }

    /** @return list<array{nombre: string, medio: string}> */
    private function puertos(string $prefijo, int $cantidad, string $medio = 'cobre'): array
    {
        return array_map(fn (int $n) => ['nombre' => $prefijo.$n, 'medio' => $medio], range(1, $cantidad));
    }

    /** Switch de 24 puertos RJ45 y 4 SFP (criterio de RF-09). */
    private function switch(int $marca, array $cambios = []): array
    {
        return array_merge([
            'tipo_dispositivo_id' => $this->tipo('Switch'),
            'fabricante_id' => $marca,
            'nombre' => 'Catalyst 2960',
            'unidades_rack' => 1,
            'puertos' => [...$this->puertos('Gi0/', 24), ...$this->puertos('SFP', 4, 'fibra')],
        ], $cambios);
    }

    /** Dispositivo de ese modelo, directo en la base. */
    private function dispositivo(int $modelo, int $marca): void
    {
        $servicio = app(ServicioInfraestructura::class);
        $edificio = $servicio->crearEdificio($servicio->crearSede(['nombre' => 'Central', 'codigo' => 'C']), ['nombre' => 'A', 'codigo' => 'A']);
        $piso = $servicio->crearPiso($edificio, ['nombre' => 'PB', 'nivel' => 0]);
        $ambiente = DB::table('ambientes')->insertGetId(['piso_id' => $piso->id, 'nombre' => 'Of. 1', 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id')]);
        DB::table('dispositivos')->insert([
            'codigo_interno' => 'EQ-0001', 'nombre' => 'SW-01', 'modelo_dispositivo_id' => $modelo, 'fabricante_id' => $marca, 'ambiente_id' => $ambiente,
        ]);
    }

    public function test_crea_un_switch_con_28_puertos_en_orden_y_lo_audita(): void
    {
        $modelo = $this->postJson(self::URL.'/modelos', $this->switch($this->marca()))
            ->assertCreated()
            ->assertJsonPath('data.marca.nombre', 'Cisco')
            ->assertJsonPath('data.tipo.nombre', 'Switch')
            ->assertJsonPath('data.estado_revision', 'aprobado')
            ->assertJsonCount(28, 'data.puertos')
            ->assertJsonPath('data.puertos.0.nombre', 'Gi0/1')
            ->assertJsonPath('data.puertos.0.tiene_caras', false)
            ->assertJsonPath('data.puertos.27.nombre', 'SFP4')
            ->assertJsonPath('data.puertos.27.posicion', 28)
            ->assertJsonPath('data.puertos.27.medio', 'fibra')
            ->json('data.id');

        $this->assertSame($this->admin->id, ModeloDispositivo::find($modelo)->creado_por);
        $this->assertTrue(Auditoria::where(['auditable_tipo' => 'modelo_dispositivo', 'auditable_id' => $modelo, 'evento' => 'creado'])->exists());
        $this->assertSame(28, Auditoria::where(['auditable_tipo' => 'plantilla_puerto', 'evento' => 'creado'])->count());
        $this->getJson(self::URL."/modelos/{$modelo}")->assertOk()->assertJsonCount(28, 'data.puertos');
    }

    public function test_los_puertos_de_un_elemento_pasivo_tienen_caras(): void
    {
        $datos = $this->switch($this->marca('Panduit'), [
            'tipo_dispositivo_id' => $this->tipo('Patch panel'), 'nombre' => 'CP24', 'puertos' => $this->puertos('', 24),
        ]);
        $modelo = $this->postJson(self::URL.'/modelos', $datos)->assertCreated()->json('data.id');
        $this->assertSame(24, PlantillaPuerto::where('tiene_caras', true)->count());

        // Las caras siguen al tipo si este cambia.
        $this->putJson(self::URL."/modelos/{$modelo}", ['tipo_dispositivo_id' => $this->tipo('Switch')] + $datos)->assertOk();
        $this->assertSame(24, PlantillaPuerto::where('tiene_caras', false)->count());
    }

    public function test_valida_los_datos_del_modelo_y_de_sus_puertos(): void
    {
        $cisco = $this->marca();
        $this->postJson(self::URL.'/modelos', [])->assertJsonValidationErrors(['tipo_dispositivo_id', 'fabricante_id', 'nombre', 'puertos']);

        $this->postJson(self::URL.'/modelos', $this->switch($cisco, [
            'unidades_rack' => 61,
            'puertos' => [['nombre' => 'Gi1', 'medio' => 'cobre'], ['nombre' => 'gi1', 'medio' => 'humo'], ['nombre' => '', 'medio' => 'fibra']],
        ]))->assertJsonValidationErrors(['unidades_rack', 'puertos.1.nombre', 'puertos.1.medio', 'puertos.2.nombre']);

        // Un rack no se monta en otro.
        $rack = ['tipo_dispositivo_id' => $this->tipo('Rack'), 'nombre' => 'AR3100', 'puertos' => []];
        $this->postJson(self::URL.'/modelos', $this->switch($cisco, $rack))->assertJsonValidationErrors('unidades_rack');
        $this->postJson(self::URL.'/modelos', $this->switch($cisco, ['unidades_rack' => null] + $rack))->assertCreated();
    }

    public function test_el_nombre_del_modelo_es_unico_por_marca(): void
    {
        $cisco = $this->marca();
        $modelo = $this->postJson(self::URL.'/modelos', $this->switch($cisco))->assertCreated()->json('data.id');

        $this->postJson(self::URL.'/modelos', $this->switch($cisco))
            ->assertJsonValidationErrors(['nombre' => 'La marca ya tiene un modelo con ese nombre.']);
        $this->postJson(self::URL.'/modelos', $this->switch($this->marca('HP')))->assertCreated();
        $this->putJson(self::URL."/modelos/{$modelo}", $this->switch($cisco))->assertOk();
    }

    public function test_editar_agrega_quita_y_reordena_puertos(): void
    {
        $marca = $this->marca();
        $modelo = $this->postJson(self::URL.'/modelos', $this->switch($marca, ['puertos' => $this->puertos('', 3)]))->json('data');
        $segundo = $modelo['puertos'][1]['id'];

        $this->putJson(self::URL."/modelos/{$modelo['id']}", $this->switch($marca, ['unidades_rack' => null, 'puertos' => [
            ['nombre' => 'Consola', 'medio' => 'consola'],
            ['nombre' => '2', 'medio' => 'fibra'],
            ['nombre' => '1', 'medio' => 'cobre'],
        ]]))
            ->assertOk()
            ->assertJsonPath('data.unidades_rack', null)
            ->assertJsonPath('data.puertos.*.nombre', ['Consola', '2', '1'])
            ->assertJsonPath('data.puertos.1.id', $segundo)
            ->assertJsonPath('data.puertos.1.medio', 'fibra');
    }

    public function test_protege_el_modelo_que_ya_tiene_dispositivos(): void
    {
        $cisco = $this->marca();
        $hp = $this->marca('HP');
        $modelo = $this->postJson(self::URL.'/modelos', $this->switch($cisco))->json('data.id');
        $this->dispositivo($modelo, $cisco);
        $url = self::URL."/modelos/{$modelo}";

        $this->putJson($url, $this->switch($cisco, ['tipo_dispositivo_id' => $this->tipo('Router')]))->assertJsonValidationErrors('tipo_dispositivo_id');
        $this->putJson($url, $this->switch($hp))->assertJsonValidationErrors('fabricante_id');
        $this->deleteJson($url)->assertJsonValidationErrors('modelo');

        // Los puertos y el nombre sí cambian: los dispositivos tienen su propia copia.
        $this->putJson($url, $this->switch($cisco, ['nombre' => 'Catalyst 2960X', 'puertos' => []]))->assertOk()->assertJsonCount(0, 'data.puertos');
    }

    public function test_marcas_unicas_y_se_elimina_solo_lo_que_no_esta_en_uso(): void
    {
        $marca = $this->marca();
        $this->postJson(self::URL.'/marcas', ['nombre' => 'Cisco'])->assertJsonValidationErrors(['nombre' => 'Ya existe una marca con ese nombre.']);
        $this->putJson(self::URL."/marcas/{$marca}", ['nombre' => 'Cisco Systems'])->assertOk()->assertJsonPath('data.nombre', 'Cisco Systems');
        $modelo = $this->postJson(self::URL.'/modelos', $this->switch($marca))->json('data.id');

        $this->getJson(self::URL.'/marcas')->assertOk()->assertJsonPath('data.0.modelos_count', 1);
        $this->deleteJson(self::URL."/marcas/{$marca}")->assertJsonValidationErrors('marca');
        $this->deleteJson(self::URL."/modelos/{$modelo}")->assertNoContent();
        $this->deleteJson(self::URL."/marcas/{$marca}")->assertNoContent();
        $this->assertSame(0, Fabricante::count() + ModeloDispositivo::count() + PlantillaPuerto::count());
        $this->assertSame(28, Auditoria::where(['auditable_tipo' => 'plantilla_puerto', 'evento' => 'eliminado'])->count());
    }

    public function test_lista_y_filtra_modelos(): void
    {
        $cisco = $this->marca();
        $hp = $this->marca('HP');
        $this->postJson(self::URL.'/modelos', $this->switch($cisco))->assertCreated();
        $this->postJson(self::URL.'/modelos', $this->switch($hp, ['nombre' => 'MSR930', 'tipo_dispositivo_id' => $this->tipo('Router'), 'puertos' => []]))->assertCreated();

        $this->getJson(self::URL.'/modelos')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.puertos_count', 28);
        $this->getJson(self::URL.'/modelos?buscar=catalyst')->assertJsonPath('data.*.nombre', ['Catalyst 2960']);
        $this->getJson(self::URL."/modelos?marca_id={$hp}")->assertJsonPath('data.*.nombre', ['MSR930']);
        $this->getJson(self::URL.'/modelos?tipo_id='.$this->tipo('Router'))->assertJsonPath('data.*.nombre', ['MSR930']);
    }

    public function test_solo_el_administrador_gestiona_marcas_y_modelos(): void
    {
        $marca = $this->marca();
        $modelo = $this->postJson(self::URL.'/modelos', $this->switch($marca))->json('data.id');

        foreach (['Encargado de red', self::OPERADOR, 'Consulta'] as $rol) {
            $this->actingAs($this->conRol($rol));
            foreach (['marcas' => $marca, 'modelos' => $modelo] as $recurso => $id) {
                $this->getJson(self::URL."/{$recurso}")->assertOk();
                // El técnico de redes crea modelos por revisar (RF-50): lo prueba ModelosPorRevisarTest.
                if (! ($rol === 'Encargado de red' && $recurso === 'modelos')) {
                    $this->postJson(self::URL."/{$recurso}", [])->assertForbidden();
                }
                $this->putJson(self::URL."/{$recurso}/{$id}", [])->assertForbidden();
                $this->deleteJson(self::URL."/{$recurso}/{$id}")->assertForbidden();
            }
            $this->getJson(self::URL."/modelos/{$modelo}")->assertOk();
        }

        $this->actingAs(Usuario::factory()->create()); // sin roles
        $this->getJson(self::URL.'/marcas')->assertForbidden();
        $this->getJson(self::URL.'/modelos')->assertForbidden();
        $this->getJson(self::URL."/modelos/{$modelo}")->assertForbidden();
    }
}
