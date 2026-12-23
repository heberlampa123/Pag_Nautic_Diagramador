<?php

namespace Tests\Feature\Modulos\Consultas;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Consultas\Servicios\ServicioExportacion;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use ConInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
    }

    private function cablear(Dispositivo $a, string $pa, Dispositivo $b, string $pb): int
    {
        return $this->postJson('/api/conexiones', [
            'tipo_cable_id' => TipoCable::where('nombre', 'UTP')->value('id'),
            'a' => ['interfaz_id' => $a->interfaces()->where('nombre', $pa)->value('id')],
            'b' => ['interfaz_id' => $b->interfaces()->where('nombre', $pb)->value('id')],
        ])->assertCreated()->json('data.id');
    }

    private function descargar(string $url): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'rep');
        file_put_contents($ruta, $this->get($url)->assertOk()->streamedContent());

        return $ruta;
    }

    public function test_inventario_agrupa_con_los_mismos_totales_que_la_lista(): void
    {
        $oficina = $this->ambiente('Oficina 1', 1);
        $switch = $this->modeloDe('Switch', 'Cisco', 'C2960');
        $this->registrarEn($oficina, $switch, ['custodio_id' => $this->custodio()->id]);
        $this->registrarEn($oficina, $switch)->forceFill(['estado' => 'averiado'])->save();
        $this->registrarEn($this->ambiente('Sala', 2), $this->modeloDe('Router', 'TP-Link', 'ER605'));

        $this->getJson('/api/reportes/inventario?agrupar=tipo')
            ->assertOk()
            ->assertJsonPath('data.*.nombre', ['Switch', 'Router'])
            ->assertJsonPath('data.0.estados', ['averiado' => 1, 'en_uso' => 1])
            ->assertJsonPath('resumen.total', $this->getJson('/api/dispositivos')->json('meta.total'));
        $this->getJson('/api/reportes/inventario?agrupar=piso&tipo_id='.$switch->tipo_dispositivo_id)
            ->assertJsonPath('data.*.nombre', ['Piso 1'])
            ->assertJsonPath('data.0.detalle', 'Edificio B · Central')
            ->assertJsonPath('resumen.total', 2);
        $this->getJson('/api/reportes/inventario?agrupar=custodio')
            ->assertJsonPath('data.*.nombre', ['Sin custodio', 'Ana Quispe']);
        $this->getJson('/api/dispositivos?sin_custodio=1')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/dispositivos?categoria_id='.$switch->tipo->categoria_dispositivo_id)->assertJsonPath('meta.total', 3);
    }

    public function test_puertos_cuenta_ocupados_libres_e_inhabilitados(): void
    {
        $oficina = $this->ambiente('Oficina 1', 1);
        $sw = $this->registrarEn($oficina, $this->modeloDe('Switch', 'Cisco', 'C1000', [['P1', 'cobre'], ['P2', 'cobre'], ['P3', 'cobre'], ['P4', 'cobre']]), ['nombre' => 'SW1']);
        $pc = $this->registrarEn($oficina, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]));
        $this->cablear($sw, 'P1', $pc, 'eth0');
        $sw->interfaces()->where('nombre', 'P2')->update(['habilitada' => false]);

        $this->getJson('/api/reportes/puertos')
            ->assertOk()
            ->assertJsonPath('data.*.nombre', ['SW1'])
            ->assertJsonPath('data.0.lugar', 'Edificio B / Piso 1 / Oficina 1')
            ->assertJsonPath('resumen', ['total' => 4, 'ocupados' => 1, 'inhabilitados' => 1, 'libres' => 2]);

        // Primero los más llenos; entre los vacíos, al final los que no tienen lugar.
        $this->registrarEn($oficina, $this->modeloDe('Switch', 'Cisco', 'C900', [['P1', 'cobre']]), ['nombre' => 'B-VACIO']);
        $this->registrarEn($oficina, $this->modeloDe('Switch', 'Cisco', 'C800', [['P1', 'cobre']]), ['nombre' => 'A-ALMACEN'])->forceFill(['ambiente_id' => null, 'estado' => 'en_almacen'])->save();
        $this->getJson('/api/reportes/puertos')->assertJsonPath('data.*.nombre', ['SW1', 'B-VACIO', 'A-ALMACEN']);
    }

    public function test_redes_cuenta_las_direcciones_usadas_de_cada_router(): void
    {
        $oficina = $this->ambiente('Oficina 1', 1);
        $router = $this->registrarEn($oficina, $this->modeloDe('Router', 'TP-Link', 'Archer', [['WAN', 'cobre'], ['LAN1', 'cobre']]), ['nombre' => 'R1']);
        $pc = $this->registrarEn($oficina, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC1']);
        $this->putJson("/api/topologia/dispositivos/{$router->id}/router", [
            'ip_lan' => '192.168.1.1', 'prefijo_lan' => 24, 'dhcp_activo' => true, 'dhcp_inicio' => '192.168.1.100', 'dhcp_fin' => '192.168.1.110', 'salida_internet' => false,
        ])->assertOk();
        $this->cablear($router, 'LAN1', $pc, 'eth0');

        $this->getJson('/api/reportes/redes')
            ->assertOk()
            ->assertJsonPath('data.0.red', '192.168.1.0/24')
            ->assertJsonPath('data.0.direcciones.*.ip', ['192.168.1.1', '192.168.1.100'])
            ->assertJsonPath('data.0.direcciones.1.dispositivo.nombre', 'PC1')
            ->assertJsonPath('resumen', ['redes' => 1, 'capacidad' => 254, 'usadas' => 2]);
    }

    public function test_movimientos_filtra_por_dia_de_bolivia_y_cuenta_cada_cable_una_vez(): void
    {
        $oficina = $this->ambiente('Oficina 1', 1);
        // 23:30 del 10 en Bolivia: en la base ya es el 11.
        $this->travelTo('2026-12-11 03:30:00');
        $sw = $this->registrarEn($oficina, $this->modeloDe('Switch', 'Cisco', 'C1000'), ['nombre' => 'SW1']);
        $pc = $this->registrarEn($oficina, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]), ['nombre' => 'PC1']);
        $this->travelTo('2026-12-12 15:00:00');
        $this->cablear($sw, 'P1', $pc, 'eth0');

        $this->getJson('/api/reportes/movimientos?desde=2026-12-10&hasta=2026-12-10')
            ->assertOk()->assertJsonPath('resumen.tipos', ['alta' => 2]);
        $this->getJson('/api/reportes/movimientos?tipo_evento=conexion')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('resumen.tipos', ['alta' => 2, 'conexion' => 1]);
        // Buscando un extremo, su lado del cable sigue apareciendo.
        $this->getJson('/api/reportes/movimientos?tipo_evento=conexion&buscar=PC1')
            ->assertJsonPath('data.0.descripcion', 'Conectado eth0 ↔ SW1 P1 (UTP).');
        $this->getJson('/api/reportes/movimientos?desde=2026-12-10&hasta=2026-12-09')
            ->assertJsonValidationErrors(['hasta' => 'La fecha «Hasta» va después de «Desde».']);
    }

    public function test_ubicar_un_equipo_es_un_solo_movimiento(): void
    {
        $this->travelTo('2026-12-12 15:00:00');
        $oficina = $this->ambiente('Oficina 1', 1);
        $sw = $this->registrarEn($oficina, $this->modeloDe('Switch', 'Cisco', 'C1000'), ['custodio_id' => $this->custodio()->id]);
        $this->travel(1)->hours();
        $this->putJson("/api/dispositivos/{$sw->id}/almacen")->assertOk();
        $this->travel(1)->hours();
        $this->putJson("/api/dispositivos/{$sw->id}/ubicar", ['ambiente_id' => $oficina->id])->assertOk();

        $this->getJson('/api/reportes/movimientos')
            ->assertJsonPath('data.*.tipo', ['Ubicación', 'Ubicación', 'Alta'])
            ->assertJsonPath('data.0.descripcion', 'Ubicado en Edificio B / Piso 1 / Oficina 1. Estado: de «En almacén» a «En uso».')
            ->assertJsonPath('data.1.descripcion', 'Devuelto al almacén desde Edificio B / Piso 1 / Oficina 1. Estado: de «En uso» a «En almacén». Custodio: de Ana Quispe a nadie.')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('resumen.total', 3);
        // Al elegir «Estado» salen todos los cambios de estado, también esos.
        $this->getJson('/api/reportes/movimientos?tipo_evento=cambio_estado')->assertJsonCount(2, 'data')->assertJsonPath('resumen.total', 3);
        $this->assertCount(4, file($this->descargar('/api/reportes/movimientos/exportar?formato=csv')));
    }

    public function test_garantias_separa_vencidas_y_por_vencer_sin_los_dados_de_baja(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $oficina = $this->ambiente('Oficina 1', 1);
        $modelo = $this->modeloDe('Switch', 'Cisco', 'C2960');
        foreach (['VENCIDA' => '2026-12-17', 'HOY' => '2026-12-18', 'LIMITE' => '2027-01-17', 'LEJOS' => '2027-01-18', 'BAJA' => '2026-12-20'] as $nombre => $hasta) {
            $this->registrarEn($oficina, $modelo, ['nombre' => $nombre, 'garantia_hasta' => $hasta]);
        }
        Dispositivo::where('nombre', 'BAJA')->update(['estado' => 'dado_de_baja']);

        // Sin elegir, el grupo más urgente con equipos.
        $this->getJson('/api/reportes/garantias')->assertJsonPath('plazo', 'vencidas')->assertJsonPath('data.*.nombre', ['VENCIDA']);
        $this->getJson('/api/reportes/garantias?buscar=LEJOS')->assertJsonPath('plazo', 'en_60')->assertJsonPath('data.*.nombre', ['LEJOS']);
        $this->getJson('/api/reportes/garantias?buscar=NADA')->assertJsonPath('plazo', 'en_30')->assertJsonCount(0, 'data');
        $this->getJson('/api/reportes/garantias?plazo=en_30')
            ->assertOk()
            ->assertJsonPath('data.*.nombre', ['HOY', 'LIMITE'])
            ->assertJsonPath('data.*.dias', [0, 30])
            ->assertJsonPath('resumen', ['vencidas' => 1, 'en_30' => 2, 'en_60' => 3, 'en_90' => 3, 'sin_dato' => 0]);
    }

    public function test_exporta_a_excel_el_resumen_y_los_equipos_y_lo_audita(): void
    {
        $autor = $this->administradorInventario = auth()->user();
        $this->travelTo('2026-12-18 12:00:00');
        $this->registrarEn($this->ambiente('Oficina 1', 1), $this->modeloDe('Switch', 'Cisco', 'C2960'), ['nombre' => '=1+1', 'numero_serie' => '00123']);

        $libro = IOFactory::load($this->descargar('/api/reportes/inventario/exportar?formato=xlsx&agrupar=tipo&estado=en_uso'));

        $this->assertSame(['Resumen', 'Equipos'], $libro->getSheetNames());
        $this->assertSame(['Switch', 1], [$libro->getSheet(0)->getCell('A5')->getValue(), $libro->getSheet(0)->getCell('C5')->getValue()]);
        $equipos = $libro->getSheet(1);
        $this->assertSame('=1+1', $equipos->getCell('A5')->getValue());
        $this->assertFalse($equipos->getCell('A5')->isFormula());
        $this->assertSame('00123', $equipos->getCell('G5')->getValue());
        $registro = Auditoria::where('evento', 'exportacion')->sole();
        $this->assertSame($autor->id, $registro->usuario_id);
        // jsonb no conserva el orden de las claves.
        $this->assertEqualsCanonicalizing(['reporte' => 'Reporte de inventario', 'formato' => 'xlsx', 'filas' => 1, 'filtros' => ['Agrupado por' => 'tipo', 'Estado' => 'En uso']], $registro->valores_nuevos);
    }

    public function test_exporta_la_lista_filtrada_a_csv_sin_formulas(): void
    {
        $oficina = $this->ambiente('Oficina 1', 1);
        $modelo = $this->modeloDe('Switch', 'Cisco', 'C2960');
        $this->registrarEn($oficina, $modelo, ['nombre' => '=1+1']);
        $this->registrarEn($oficina, $modelo, ['nombre' => 'OTRO']);

        $lineas = file($this->descargar('/api/dispositivos/exportar?formato=csv&buscar='.urlencode('=1+1')));

        $this->assertCount(2, $lineas);
        $this->assertStringStartsWith("\u{FEFF}Nombre;Tipo;", $lineas[0]);
        $this->assertStringStartsWith("'=1+1;Switch;", $lineas[1]);
    }

    public function test_descarga_un_pdf(): void
    {
        $this->registrarEn($this->ambiente('Oficina 1', 1), $this->modeloDe('Switch', 'Cisco', 'C2960'), ['nombre' => '<b>SW</b> ↔ ñandú']);

        $respuesta = $this->get('/api/dispositivos/exportar?formato=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringContainsString('.pdf', $respuesta->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $respuesta->streamedContent());
    }

    public function test_hoja_para_imprimir_escapa_los_textos_y_queda_en_la_auditoria(): void
    {
        $this->registrarEn($this->ambiente('Oficina 1', 1), $this->modeloDe('Switch', 'Cisco', 'C2960'), ['nombre' => '<script>alert(1)</script>']);

        $html = $this->get('/api/dispositivos/exportar?formato=html')->assertOk()->streamedContent();

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->getJson('/api/auditoria?evento=exportacion')->assertJsonPath('data.0.resumen', 'Impresión, 1 filas');
    }

    public function test_el_pdf_admite_menos_filas_si_tiene_mas_columnas(): void
    {
        $exportar = fn (int $filas, int $columnas) => app(ServicioExportacion::class)->descargar(
            Request::create('/', parameters: ['formato' => 'pdf'])->setUserResolver(fn () => auth()->user()), 'Prueba', [],
            [new Hoja('Prueba', array_map(fn ($n) => "C{$n}", range(1, $columnas)), $filas, fn () => [])],
        );

        $this->assertSame(200, $exportar(1000, 6)->getStatusCode());
        $this->expectExceptionMessage('Son 700 filas y el PDF admite 600: use Excel o agregue filtros.');
        $exportar(700, 10);
    }

    public function test_rechaza_un_formato_desconocido_sin_auditarlo(): void
    {
        $this->getJson('/api/reportes/puertos/exportar?formato=doc')->assertJsonValidationErrors(['formato' => 'Elija Excel, CSV, PDF o imprimir.']);

        $this->assertSame(0, Auditoria::where('evento', 'exportacion')->count());
    }

    #[DataProvider('reportes')]
    public function test_cada_reporte_se_exporta_en_todos_los_formatos(string $reporte): void
    {
        $this->registrarEn($this->ambiente('Oficina 1', 1), $this->modeloDe('Router', 'TP-Link', 'ER605'), ['garantia_hasta' => '2030-01-01']);

        foreach (['xlsx', 'csv', 'pdf', 'html'] as $formato) {
            $this->get("/api/reportes/{$reporte}/exportar?formato={$formato}")->assertOk();
        }

        $this->assertSame(4, Auditoria::where('evento', 'exportacion')->count());
    }

    public static function reportes(): array
    {
        return array_combine($r = ['inventario', 'puertos', 'redes', 'movimientos', 'garantias'], array_map(fn ($x) => [$x], $r));
    }

    public function test_consulta_solo_ve_su_ambito_y_no_los_custodios(): void
    {
        $modelo = $this->modeloDe('Switch', 'Cisco', 'C2960');
        $mio = $this->ambiente('Oficina 1', 1);
        $this->registrarEn($mio, $modelo, ['nombre' => 'MIO', 'custodio_id' => $this->custodio()->id]);
        $this->registrarEn($this->ambiente('Oficina 2', 2), $modelo, ['nombre' => 'AJENO']);

        $this->actingAs($this->conRol('Consulta', 'ambiente', $mio->id));

        $this->getJson('/api/reportes/inventario')->assertJsonPath('resumen.total', 1);
        $this->getJson('/api/reportes/puertos')->assertJsonPath('data.*.nombre', ['MIO']);
        $this->getJson('/api/reportes/movimientos')->assertJsonPath('data.*.dispositivo.nombre', ['MIO']);
        $this->getJson('/api/reportes/inventario?agrupar=custodio')->assertJsonValidationErrors('agrupar');
        $csv = file_get_contents($this->descargar('/api/dispositivos/exportar?formato=csv'));
        $this->assertStringContainsString('MIO', $csv);
        $this->assertStringNotContainsString('AJENO', $csv);
        $this->assertStringNotContainsString('Ana Quispe', $csv);
    }

    public function test_exige_permiso_de_consulta(): void
    {
        $this->actingAs(Usuario::factory()->create());

        $this->getJson('/api/reportes/inventario')->assertForbidden();
        $this->getJson('/api/reportes/inventario/exportar?formato=csv')->assertForbidden();
    }
}
