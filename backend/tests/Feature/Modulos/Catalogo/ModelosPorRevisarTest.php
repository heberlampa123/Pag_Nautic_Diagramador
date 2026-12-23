<?php

namespace Tests\Feature\Modulos\Catalogo;

use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class ModelosPorRevisarTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/catalogo/modelos';

    private Usuario $admin;

    private Ambiente $oficina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->admin = $this->conRol('Administrador del sistema'));
        $this->oficina = $this->ambiente('Oficina 1', 1);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'tipo_dispositivo_id' => TipoDispositivo::where('nombre', 'Switch')->value('id'),
            'fabricante_id' => Fabricante::firstOrCreate(['nombre' => 'TP-Link'])->id,
            'nombre' => 'TL-SG108',
            'unidades_rack' => null,
            'puertos' => [['nombre' => 'Gi1', 'medio' => 'cobre'], ['nombre' => 'Gi2', 'medio' => 'cobre']],
        ], $cambios);
    }

    public function test_un_tecnico_crea_un_modelo_que_queda_por_revisar_y_se_usa_de_inmediato(): void
    {
        $tecnico = $this->conRegistro('institucion', null);
        $this->actingAs($tecnico);

        $id = $this->postJson(self::URL, $this->datos())
            ->assertCreated()
            ->assertJsonPath('data.estado_revision', 'por_revisar')
            ->json('data.id');
        $this->registrarEn($this->oficina, ModeloDispositivo::findOrFail($id));

        $this->actingAs($this->admin);
        $this->postJson(self::URL, $this->datos(['nombre' => 'TL-SG116']))->assertJsonPath('data.estado_revision', 'aprobado');
        $this->getJson(self::URL.'?revision=por_revisar')
            ->assertJsonPath('data.*.nombre', ['TL-SG108'])
            ->assertJsonPath('data.0.dispositivos_count', 1)
            ->assertJsonPath('data.0.creado_por', $tecnico->nombre);
    }

    public function test_el_tecnico_no_edita_ni_valida_modelos_y_soporte_no_los_crea(): void
    {
        $modelo = $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960');
        $modelo->update(['estado_revision' => 'por_revisar']);

        $this->actingAs($this->conRol('Encargado de red'));
        $this->putJson(self::URL."/{$modelo->id}", $this->datos())->assertForbidden();
        $this->postJson(self::URL."/{$modelo->id}/aprobar")->assertForbidden();
        $this->postJson(self::URL."/{$modelo->id}/fusionar", ['destino_id' => $modelo->id])->assertForbidden();

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->postJson(self::URL, $this->datos())->assertForbidden();
    }

    public function test_el_administrador_corrige_y_aprueba(): void
    {
        $modelo = $this->modeloDe('Switch', 'TP-Link', 'TL-SG10');
        $modelo->update(['estado_revision' => 'por_revisar']);

        $this->putJson(self::URL."/{$modelo->id}", $this->datos(['nombre' => 'TL-SG108E']))
            ->assertOk()
            ->assertJsonPath('data.nombre', 'TL-SG108E')
            ->assertJsonPath('data.estado_revision', 'por_revisar');
        $this->postJson(self::URL."/{$modelo->id}/aprobar")->assertOk()->assertJsonPath('data.estado_revision', 'aprobado');
    }

    public function test_al_fusionar_los_dispositivos_pasan_al_modelo_correcto_con_sus_puertos_y_evento(): void
    {
        $correcto = $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960', [['Fa0/1', 'cobre'], ['Gi0/1', 'fibra'], ['CON', 'consola']]);
        $revisar = $this->modeloDe('Switch', 'Cisko', 'catalist 2960', [['Fa0/1', 'cobre'], ['X', 'cobre']]);
        $revisar->update(['estado_revision' => 'por_revisar']);
        $dispositivo = $this->registrarEn($this->oficina, $revisar);
        $dispositivo->interfaces()->where('nombre', 'Fa0/1')->update(['habilitada' => false]);

        $this->postJson(self::URL."/{$revisar->id}/fusionar", ['destino_id' => $correcto->id])
            ->assertOk()
            ->assertJsonPath('data.id', $correcto->id);

        $this->assertModelMissing($revisar);
        $dispositivo->refresh();
        $this->assertSame($correcto->id, $dispositivo->modelo_dispositivo_id);
        $this->assertSame($correcto->fabricante_id, $dispositivo->fabricante_id);
        $this->assertSame(['Fa0/1', 'Gi0/1', 'CON'], $dispositivo->interfaces()->pluck('nombre')->all());
        $this->assertFalse($dispositivo->interfaces()->where('nombre', 'Fa0/1')->value('habilitada'));
        $evento = $dispositivo->eventos()->where('tipo_evento', 'fusion_modelo')->sole();
        $this->assertSame('Cisko catalist 2960', $evento->datos['modelo_anterior']['nombre']);
        $this->assertSame($this->admin->id, $evento->realizado_por);
    }

    public function test_la_fusion_exige_modelo_por_revisar_del_mismo_tipo_y_sin_series_repetidas(): void
    {
        $correcto = $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960');
        $router = $this->modeloDe('Router', 'Cisco', 'ISR 4321');
        $revisar = $this->modeloDe('Switch', 'Cisko', 'C2960');
        $fusionar = fn (ModeloDispositivo $origen, ModeloDispositivo $destino) => $this->postJson(self::URL."/{$origen->id}/fusionar", ['destino_id' => $destino->id]);

        $fusionar($revisar, $correcto)->assertJsonValidationErrors(['modelo' => 'Solo se fusiona un modelo por revisar.']);
        $revisar->update(['estado_revision' => 'por_revisar']);
        $fusionar($revisar, $router)->assertJsonValidationErrors(['destino_id' => 'El modelo correcto debe ser del mismo tipo.']);
        $fusionar($revisar, $revisar)->assertJsonValidationErrors(['destino_id' => 'Elija otro modelo.']);

        $existente = $this->registrarEn($this->oficina, $correcto, ['numero_serie' => 'FOC1']);
        $this->registrarEn($this->oficina, $revisar, ['numero_serie' => 'foc1']);
        $fusionar($revisar, $correcto)
            ->assertJsonValidationErrors(['destino_id' => "La serie FOC1 ya la tiene {$existente->codigo_interno} ({$existente->nombre}) en esa marca."]);
        $this->assertModelExists($revisar);
    }
}
