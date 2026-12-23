<?php

namespace Tests\Feature\Modulos\TopologiaFisica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class ConexionesTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $sala;

    private Dispositivo $switch;

    private Dispositivo $pc;

    private Dispositivo $patch;

    private TipoCable $utp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->sala = $this->ambiente('Sala de servidores', 1);
        $this->switch = $this->registrarEn($this->sala, $this->modeloDe('Switch', 'Cisco', 'C1000', [['Gi0/1', 'cobre'], ['Gi0/2', 'cobre'], ['Te0/1', 'fibra']]), ['nombre' => 'SW-01']);
        $this->pc = $this->registrarEn($this->sala, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC-01']);
        $this->patch = $this->registrarEn($this->sala, $this->modeloDe('Patch panel', 'Panduit', 'PP24', [['1', 'cobre'], ['2', 'cobre']]), ['nombre' => 'PP-01']);
        $this->utp = TipoCable::where('nombre', 'UTP')->firstOrFail();
    }

    private function puerto(Dispositivo $d, string $nombre): int
    {
        return $d->interfaces()->where('nombre', $nombre)->value('id');
    }

    private function conectar(array $a, array $b, array $extra = []): TestResponse
    {
        return $this->postJson('/api/conexiones', ['tipo_cable_id' => $this->utp->id, 'a' => $a, 'b' => $b] + $extra);
    }

    public function test_conecta_dos_puertos_y_registra_el_evento_en_ambos_equipos(): void
    {
        $id = $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/1')], ['interfaz_id' => $this->puerto($this->pc, 'eth0')])
            ->assertCreated()
            ->assertJsonPath('data.incompleta', true)
            ->assertJsonPath('data.otro.dispositivo.nombre', 'PC-01')
            ->json('data.id');

        foreach ([$this->switch, $this->pc] as $d) {
            $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $d->id, 'tipo_evento' => 'conexion']);
        }
        $this->getJson("/api/dispositivos/{$this->pc->id}/conexiones")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.propio.puerto', 'eth0')
            ->assertJsonPath('data.0.otro.puerto', 'Gi0/1');

        // Completar los datos después (CU-09, paso 7).
        $categoria = $this->utp->categorias()->firstOrFail();
        $this->putJson("/api/conexiones/{$id}", ['categoria_cable_id' => $categoria->id, 'tramo' => 'parcheo', 'etiqueta' => 'C-001', 'longitud_m' => 2.5])
            ->assertOk()->assertJsonPath('data.incompleta', false)->assertJsonPath('data.longitud_m', 2.5);
        $otra = TipoCable::where('nombre', 'Fibra monomodo')->firstOrFail()->categorias()->first();
        if ($otra) {
            $this->putJson("/api/conexiones/{$id}", ['categoria_cable_id' => $otra->id])
                ->assertJsonValidationErrors(['categoria_cable_id' => 'La categoría no corresponde al cable UTP.']);
        }
    }

    public function test_rechaza_puerto_ocupado_medio_incompatible_e_inhabilitado_y_el_mismo_equipo(): void
    {
        $gi1 = $this->puerto($this->switch, 'Gi0/1');
        $this->conectar(['interfaz_id' => $gi1], ['interfaz_id' => $this->puerto($this->pc, 'eth0')])->assertCreated();

        // RN-05: una conexión activa por interfaz.
        $this->conectar(['interfaz_id' => $gi1], ['interfaz_id' => $this->puerto($this->patch, '1')])
            ->assertJsonValidationErrors(['a.interfaz_id' => 'El puerto Gi0/1 ya está ocupado.']);
        // RN-06: medio compatible.
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Te0/1')], ['interfaz_id' => $this->puerto($this->patch, '1')])
            ->assertJsonValidationErrors(['a.interfaz_id' => 'El puerto SW-01 Te0/1 es de fibra y el cable UTP es de cobre.']);
        // RN-07: no consigo mismo.
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/2')], ['interfaz_id' => $this->puerto($this->switch, 'Te0/1')])
            ->assertJsonValidationErrors(['b.interfaz_id' => 'No se conecta un dispositivo consigo mismo.']);
        // RN-44: inhabilitado.
        $this->switch->interfaces()->where('nombre', 'Gi0/2')->update(['habilitada' => false]);
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/2')], ['interfaz_id' => $this->puerto($this->patch, '1')])
            ->assertJsonValidationErrors(['a.interfaz_id' => 'El puerto SW-01 Gi0/2 está inhabilitado.']);

        $puertos = collect($this->getJson("/api/dispositivos/{$this->switch->id}/puertos-disponibles?tipo_cable_id={$this->utp->id}")
            ->assertOk()->json('data.puertos'))->keyBy('nombre');
        $this->assertSame(['Ocupado', 'Inhabilitado', 'Medio fibra'], [$puertos['Gi0/1']['motivo'], $puertos['Gi0/2']['motivo'], $puertos['Te0/1']['motivo']]);
    }

    public function test_en_un_pasivo_cada_cara_admite_su_propia_conexion_y_propone_la_cara_segun_el_tramo(): void
    {
        $pp1 = $this->puerto($this->patch, '1');
        // RN-43: horizontal → posterior; parcheo → frontal.
        $this->assertSame('posterior', collect($this->getJson("/api/dispositivos/{$this->patch->id}/puertos-disponibles?tramo=horizontal")->json('data.puertos'))->first()['cara_propuesta']);
        $this->assertSame('frontal', collect($this->getJson("/api/dispositivos/{$this->patch->id}/puertos-disponibles?tramo=parcheo")->json('data.puertos'))->first()['cara_propuesta']);

        $this->conectar(['interfaz_id' => $pp1], ['interfaz_id' => $this->puerto($this->pc, 'eth0')], ['tramo' => 'horizontal'])
            ->assertCreated()->assertJsonPath('data.propio.cara', 'posterior');
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/1')], ['interfaz_id' => $pp1], ['tramo' => 'parcheo'])
            ->assertCreated()->assertJsonPath('data.otro.cara', 'frontal');
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/2')], ['interfaz_id' => $pp1, 'cara' => 'frontal'])
            ->assertJsonValidationErrors(['b.interfaz_id' => 'El puerto 1 (frontal) ya está ocupado.']);
    }

    public function test_cada_puerto_ocupado_indica_su_cable_y_hacia_donde_va(): void
    {
        $pp1 = $this->puerto($this->patch, '1');
        $parcheo = $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/1')], ['interfaz_id' => $pp1], ['tramo' => 'parcheo'])->json('data.id');
        $horizontal = $this->conectar(['interfaz_id' => $pp1], ['interfaz_id' => $this->puerto($this->pc, 'eth0')], ['tramo' => 'horizontal'])->json('data.id');

        $panel = collect($this->getJson("/api/dispositivos/{$this->patch->id}/puertos-disponibles")->json('data.puertos'))->keyBy('nombre');
        $this->assertEqualsCanonicalizing([
            ['id' => $parcheo, 'cara' => 'frontal', 'hacia' => 'SW-01 · Gi0/1', 'color' => null, 'vlan' => null],
            ['id' => $horizontal, 'cara' => 'posterior', 'hacia' => 'PC-01 · eth0', 'color' => null, 'vlan' => null],
        ], $panel['1']['conexiones']);
        $switch = collect($this->getJson("/api/dispositivos/{$this->switch->id}/puertos-disponibles")->json('data.puertos'))->keyBy('nombre');
        $this->assertSame([['id' => $parcheo, 'cara' => 'unica', 'hacia' => 'PP-01 · 1 (frontal)', 'color' => null, 'vlan' => null]], $switch['Gi0/1']['conexiones']);
        $this->assertSame([], $switch['Gi0/2']['conexiones']);
    }

    public function test_desconectar_la_deja_en_el_historial_y_libera_el_puerto(): void
    {
        $gi1 = $this->puerto($this->switch, 'Gi0/1');
        $id = $this->conectar(['interfaz_id' => $gi1], ['interfaz_id' => $this->puerto($this->pc, 'eth0')])->json('data.id');

        $this->postJson("/api/conexiones/{$id}/desconectar", ['motivo' => 'Retiro del equipo'])->assertOk()->assertJsonPath('data.motivo_fin', 'Retiro del equipo');
        $this->assertNotNull(Conexion::find($id)->fin_en);
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $this->pc->id, 'tipo_evento' => 'desconexion', 'motivo' => 'Retiro del equipo']);
        $this->postJson("/api/conexiones/{$id}/desconectar")->assertJsonValidationErrors(['conexion']);

        $this->getJson("/api/dispositivos/{$this->pc->id}/conexiones")->assertJsonCount(0, 'data');
        $this->getJson("/api/dispositivos/{$this->pc->id}/conexiones?historial=1")->assertJsonCount(1, 'data');
        // El puerto quedó libre (RN-31).
        $this->conectar(['interfaz_id' => $gi1], ['interfaz_id' => $this->puerto($this->patch, '2')])->assertCreated();
    }

    public function test_reemplazar_cierra_la_anterior_y_registra_la_nueva(): void
    {
        $eth0 = $this->puerto($this->pc, 'eth0');
        $id = $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/1')], ['interfaz_id' => $eth0])->json('data.id');

        $nueva = $this->postJson("/api/conexiones/{$id}/reemplazar", [
            'tipo_cable_id' => $this->utp->id, 'motivo' => 'Puerto dañado',
            'a' => ['interfaz_id' => $this->puerto($this->switch, 'Gi0/2')], 'b' => ['interfaz_id' => $eth0],
        ])->assertCreated()->json('data.id');

        $this->assertNotNull(Conexion::find($id)->fin_en);
        $this->assertSame('Reemplazo: Puerto dañado', Conexion::find($id)->motivo_fin);
        $this->assertNull(Conexion::find($nueva)->fin_en);
    }

    public function test_exige_permiso_en_el_ambito_de_ambos_equipos(): void
    {
        $otro = $this->registrarEn($this->ambiente('Laboratorio', 2), $this->modeloDe('PC de escritorio', 'HP', 'Elite', [['eth0', 'cobre']]), ['nombre' => 'PC-LAB']);
        $tecnico = $this->conRol('Encargado de red', 'ambiente', $this->sala->id);
        $this->actingAs($tecnico);

        // RN-18: sin permiso en el ambiente del otro equipo.
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/1')], ['interfaz_id' => $this->puerto($otro, 'eth0')])->assertForbidden();
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/1')], ['interfaz_id' => $this->puerto($this->pc, 'eth0')])->assertCreated();

        $this->actingAs($this->conRol('Consulta'));
        $this->conectar(['interfaz_id' => $this->puerto($this->switch, 'Gi0/2')], ['interfaz_id' => $this->puerto($this->patch, '1')])->assertForbidden();
    }
}
