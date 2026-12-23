<?php

namespace Tests\Feature\Modulos\Catalogo;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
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

class CatalogoTiposTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/catalogo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    private function conRol(string $rol): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $this->rolId($rol), 'ambito_tipo' => 'institucion']);

        return $usuario;
    }

    private function categoria(string $nombre = 'Periféricos'): int
    {
        return $this->postJson(self::URL.'/categorias', ['nombre' => $nombre])->assertCreated()->json('data.id');
    }

    /** Datos del tipo "Impresora" con 3 atributos, uno obligatorio (criterio de RF-08). */
    private function impresora(int $categoria, array $cambios = []): array
    {
        return array_merge([
            'categoria_dispositivo_id' => $categoria,
            'nombre' => 'Impresora',
            'icono' => 'impresora',
            'es_pasivo' => false,
            'es_rack' => false,
            'prefijo_nombre' => 'imp',
            'atributos' => [
                ['etiqueta' => 'Tecnología', 'tipo_dato' => 'lista', 'obligatorio' => true, 'opciones' => ['Láser', 'Tinta']],
                ['etiqueta' => 'Páginas por minuto', 'tipo_dato' => 'entero', 'obligatorio' => false],
                ['etiqueta' => 'A color', 'tipo_dato' => 'booleano', 'obligatorio' => false],
            ],
        ], $cambios);
    }

    /** Dispositivo de ese tipo con valores de atributos, directo en la base (su API llega en la tarea 4). */
    private function dispositivoConValores(int $tipo, array $valores): void
    {
        $servicio = app(ServicioInfraestructura::class);
        $edificio = $servicio->crearEdificio($servicio->crearSede(['nombre' => 'Central', 'codigo' => 'C']), ['nombre' => 'A', 'codigo' => 'A']);
        $piso = $servicio->crearPiso($edificio, ['nombre' => 'PB', 'nivel' => 0]);
        $ambiente = DB::table('ambientes')->insertGetId(['piso_id' => $piso->id, 'nombre' => 'Of. 1', 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id')]);
        $marca = DB::table('fabricantes')->insertGetId(['nombre' => 'HP']);
        $modelo = DB::table('modelos_dispositivo')->insertGetId(['tipo_dispositivo_id' => $tipo, 'fabricante_id' => $marca, 'nombre' => 'M404']);
        DB::table('dispositivos')->insert([
            'codigo_interno' => 'EQ-0001', 'nombre' => 'IMP-01', 'modelo_dispositivo_id' => $modelo, 'fabricante_id' => $marca,
            'ambiente_id' => $ambiente, 'atributos' => json_encode($valores),
        ]);
    }

    public function test_crea_un_tipo_con_icono_y_atributos_y_lo_audita(): void
    {
        $tipo = $this->postJson(self::URL.'/tipos', $this->impresora($this->categoria()))
            ->assertCreated()
            ->assertJsonPath('data.prefijo_nombre', 'IMP')
            ->assertJsonPath('data.categoria.nombre', 'Periféricos')
            ->assertJsonPath('data.atributos.0.clave', 'tecnologia')
            ->assertJsonPath('data.atributos.0.opciones', ['Láser', 'Tinta'])
            ->assertJsonPath('data.atributos.0.obligatorio', true)
            ->assertJsonPath('data.atributos.1.clave', 'paginas_por_minuto')
            ->json('data.id');

        $this->getJson(self::URL.'/tipos')->assertOk()->assertJsonPath('data.0.atributos_count', 3);
        $this->getJson(self::URL."/tipos/{$tipo}")->assertOk()->assertJsonCount(3, 'data.atributos');
        $this->assertTrue(Auditoria::where(['auditable_tipo' => 'tipo_dispositivo', 'auditable_id' => $tipo, 'evento' => 'creado'])->exists());
        $this->assertSame(3, Auditoria::where(['auditable_tipo' => 'definicion_atributo', 'evento' => 'creado'])->count());
    }

    public function test_valida_los_datos_del_tipo_y_de_sus_atributos(): void
    {
        $categoria = $this->categoria();
        $this->postJson(self::URL.'/tipos', [])
            ->assertJsonValidationErrors(['categoria_dispositivo_id', 'nombre', 'icono', 'es_pasivo', 'es_rack', 'atributos']);

        $this->postJson(self::URL.'/tipos', $this->impresora($categoria, [
            'icono' => 'nave_espacial',
            'es_pasivo' => true,
            'es_rack' => true,
            'prefijo_nombre' => 'A-1',
            'atributos' => [
                ['etiqueta' => 'Color', 'tipo_dato' => 'lista', 'obligatorio' => false],
                ['etiqueta' => 'color', 'tipo_dato' => 'imagen', 'obligatorio' => false],
            ],
        ]))->assertJsonValidationErrors(['icono', 'es_rack', 'prefijo_nombre', 'atributos.0.opciones', 'atributos.1.etiqueta', 'atributos.1.tipo_dato']);

        $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->assertCreated();
        $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->assertJsonValidationErrors(['nombre' => 'Ya existe un tipo con ese nombre.']);
    }

    public function test_editar_conserva_la_clave_reordena_agrega_y_quita_atributos(): void
    {
        $categoria = $this->categoria();
        $tipo = $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->json('data');
        [$tecnologia, $paginas] = $tipo['atributos'];

        $this->putJson(self::URL."/tipos/{$tipo['id']}", $this->impresora($categoria, ['prefijo_nombre' => null, 'atributos' => [
            ['etiqueta' => 'Tecnología', 'tipo_dato' => 'texto', 'obligatorio' => false],
            ['id' => $paginas['id'], 'etiqueta' => 'Velocidad', 'tipo_dato' => 'numero', 'obligatorio' => true],
            ['id' => $tecnologia['id'], 'etiqueta' => 'Método', 'tipo_dato' => 'lista', 'obligatorio' => true, 'opciones' => ['Láser']],
        ]]))
            ->assertOk()
            ->assertJsonPath('data.prefijo_nombre', null)
            ->assertJsonCount(3, 'data.atributos')
            ->assertJsonPath('data.atributos.0.clave', 'tecnologia_2') // la clave anterior sigue ocupada
            ->assertJsonPath('data.atributos.1.clave', 'paginas_por_minuto')
            ->assertJsonPath('data.atributos.1.etiqueta', 'Velocidad')
            ->assertJsonPath('data.atributos.2.clave', 'tecnologia');

        $this->assertFalse(DefinicionAtributo::where('clave', 'a_color')->exists());
    }

    public function test_no_acepta_atributos_de_otro_tipo(): void
    {
        $categoria = $this->categoria();
        $ajeno = $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->json('data.atributos.0.id');
        $datos = $this->impresora($categoria, ['nombre' => 'Escáner', 'atributos' => []]);
        $tipo = $this->postJson(self::URL.'/tipos', $datos)->json('data.id');

        $datos['atributos'] = [['id' => $ajeno, 'etiqueta' => 'X', 'tipo_dato' => 'texto', 'obligatorio' => false]];
        $this->putJson(self::URL."/tipos/{$tipo}", $datos)->assertJsonValidationErrors('atributos.0.id');
    }

    public function test_protege_lo_que_ya_usan_los_dispositivos(): void
    {
        $categoria = $this->categoria();
        $tipo = $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->json('data');
        $this->dispositivoConValores($tipo['id'], ['tecnologia' => 'Láser']);
        $url = self::URL."/tipos/{$tipo['id']}";
        $atributos = $tipo['atributos'];
        $con = fn (array $atributos) => $this->impresora($categoria, ['atributos' => $atributos]);

        // Quitar el atributo, cambiar su tipo de dato o quitar la opción usada.
        $this->putJson($url, $con([$atributos[1]]))->assertJsonValidationErrors('atributos');
        $this->putJson($url, $con([['tipo_dato' => 'texto', 'opciones' => null] + $atributos[0]]))->assertJsonValidationErrors('atributos.0.tipo_dato');
        $this->putJson($url, $con([['opciones' => ['Tinta']] + $atributos[0]]))->assertJsonValidationErrors('atributos.0.opciones');
        $this->putJson($url, ['es_pasivo' => true] + $con($atributos))->assertJsonValidationErrors('es_pasivo');
        $this->deleteJson($url)->assertJsonValidationErrors('tipo');
        $this->assertSame(3, DefinicionAtributo::count()); // nada quedó a medias

        // Lo que no está en uso sí cambia.
        $this->putJson($url, $con([['opciones' => ['Láser', 'Matricial']] + $atributos[0]]))
            ->assertOk()->assertJsonCount(1, 'data.atributos');
    }

    public function test_elimina_tipos_y_categorias_sin_uso(): void
    {
        $categoria = $this->categoria();
        $tipo = $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->json('data.id');

        $this->deleteJson(self::URL."/categorias/{$categoria}")->assertJsonValidationErrors('categoria');
        $this->deleteJson(self::URL."/tipos/{$tipo}")->assertNoContent();
        $this->deleteJson(self::URL."/categorias/{$categoria}")->assertNoContent();
        $this->assertSame(0, TipoDispositivo::count() + CategoriaDispositivo::count() + DefinicionAtributo::count());
        $this->assertSame(3, Auditoria::where(['auditable_tipo' => 'definicion_atributo', 'evento' => 'eliminado'])->count());
    }

    public function test_categorias_unicas_y_tipos_filtrados_por_categoria(): void
    {
        $perifericos = $this->categoria();
        $telefonia = $this->categoria('Telefonía');
        $this->postJson(self::URL.'/categorias', ['nombre' => 'Telefonía'])->assertJsonValidationErrors('nombre');
        $this->putJson(self::URL."/categorias/{$telefonia}", ['nombre' => 'Telefonía IP'])->assertOk()->assertJsonPath('data.nombre', 'Telefonía IP');
        $this->postJson(self::URL.'/tipos', $this->impresora($perifericos))->assertCreated();

        $this->getJson(self::URL.'/categorias')->assertJsonCount(2, 'data')->assertJsonPath('data.0.tipos_count', 1);
        $this->getJson(self::URL."/tipos?categoria_id={$telefonia}")->assertJsonCount(0, 'data');
        $this->getJson(self::URL."/tipos?categoria_id={$perifericos}")->assertJsonCount(1, 'data');
    }

    public function test_solo_el_administrador_gestiona_el_catalogo(): void
    {
        $categoria = $this->categoria();
        $tipo = $this->postJson(self::URL.'/tipos', $this->impresora($categoria))->json('data.id');

        foreach (['Encargado de red', self::OPERADOR, 'Consulta'] as $rol) {
            $this->actingAs($this->conRol($rol));
            $this->getJson(self::URL.'/tipos')->assertOk();
            $this->getJson(self::URL."/tipos/{$tipo}")->assertOk();
            $this->getJson(self::URL.'/categorias')->assertOk();
            $this->postJson(self::URL.'/categorias', [])->assertForbidden();
            $this->putJson(self::URL."/categorias/{$categoria}", [])->assertForbidden();
            $this->deleteJson(self::URL."/categorias/{$categoria}")->assertForbidden();
            $this->postJson(self::URL.'/tipos', [])->assertForbidden();
            $this->putJson(self::URL."/tipos/{$tipo}", [])->assertForbidden();
            $this->deleteJson(self::URL."/tipos/{$tipo}")->assertForbidden();
        }

        $this->actingAs(Usuario::factory()->create()); // sin roles
        $this->getJson(self::URL.'/tipos')->assertForbidden();
        $this->getJson(self::URL.'/categorias')->assertForbidden();
    }

    public function test_el_seeder_crea_el_inventario_inicial_una_sola_vez(): void
    {
        $this->seed(CatalogoSeeder::class);
        $this->seed(CatalogoSeeder::class);

        $this->assertSame(4, CategoriaDispositivo::count());
        $this->assertSame(15, TipoDispositivo::count());
        $this->assertTrue(TipoDispositivo::where('nombre', 'Patch panel')->value('es_pasivo'));
        $this->assertTrue(TipoDispositivo::where('nombre', 'Rack')->value('es_rack'));
        $this->assertSame(
            ['procesador', 'memoria_ram_gb', 'almacenamiento_gb', 'sistema_operativo'],
            TipoDispositivo::where('nombre', 'Servidor')->first()->atributos->pluck('clave')->all(),
        );
        $this->assertEmpty(array_diff(TipoDispositivo::pluck('icono')->all(), TipoDispositivo::ICONOS));
    }
}
