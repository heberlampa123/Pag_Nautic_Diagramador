<?php

namespace Tests\Feature\Modulos\Importacion;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Importacion\Servicios\LectorPlanilla;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class ImportacionTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private const URL = '/api/importacion';

    private Usuario $admin;

    private Ambiente $laboratorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->admin = $this->conRol('Administrador del sistema'));
        $this->laboratorio = $this->ambiente('Laboratorio 3', 2); // Central / Edificio B / Piso 2
        $this->modeloDe('Switch', 'Cisco', 'Catalyst 2960');
        $this->modeloDe('Rack', 'APC', 'NetShelter', []);
    }

    /** Planilla con las hojas indicadas: nombre => filas (sin encabezado). */
    private function excel(array $estructura = [], array $dispositivos = []): UploadedFile
    {
        $libro = new Spreadsheet;
        $libro->getActiveSheet()->setTitle('Estructura')->fromArray([array_values(LectorPlanilla::ESTRUCTURA), ...$estructura], null, 'A1', true);
        $libro->createSheet()->setTitle('Dispositivos')->fromArray([array_values(LectorPlanilla::DISPOSITIVOS), ...$dispositivos], null, 'A1', true);
        $ruta = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($libro))->save($ruta);

        return new UploadedFile($ruta, 'inventario.xlsx', null, null, true);
    }

    /** Tipo, Modelo, Nombre, Código, Serie, MAC, Estado, Ubicación, Capacidad, Adquisición, Proveedor, Garantía */
    private function equipo(array $cambios = []): array
    {
        return array_values(array_merge([
            'tipo' => 'Switch', 'modelo' => 'Cisco Catalyst 2960', 'nombre' => 'SW-IMP-01', 'codigo' => 'UPEA-1', 'serie' => 'FOC1',
            'mac' => 'aabb.ccdd.eeff', 'estado' => 'En uso', 'ubicacion' => 'Central / Edificio B / Piso 2 / Laboratorio 3',
            'capacidad' => null, 'adquisicion' => '15/03/2024', 'proveedor' => null, 'garantia' => null,
        ], $cambios));
    }

    private function revisar(UploadedFile $archivo)
    {
        return $this->post(self::URL.'/revisar', ['archivo' => $archivo], ['Accept' => 'application/json']);
    }

    public function test_la_plantilla_trae_las_hojas_y_las_listas_validas(): void
    {
        $respuesta = $this->get(self::URL.'/plantilla')->assertOk()->assertDownload('plantilla_importacion.xlsx');
        $ruta = tempnam(sys_get_temp_dir(), 'pla').'.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = IOFactory::load($ruta);

        $this->assertSame(['Dispositivos', 'Estructura', 'Ejemplo', 'Listas'], $libro->getSheetNames());
        $this->assertSame('Modelo *', $libro->getSheetByName('Dispositivos')->getCell('B1')->getValue());
        $this->assertSame('Cisco Catalyst 2960', $libro->getSheetByName('Ejemplo')->getCell('B5')->getValue());
        // Subida tal cual, el ejemplo no cuenta como filas.
        $this->revisar(new UploadedFile($ruta, 'plantilla.xlsx', null, null, true))->assertJsonValidationErrors(['archivo' => 'No se encontraron filas']);
        $listas = $libro->getSheetByName('Listas');
        $this->assertContains('Cisco Catalyst 2960', collect($listas->rangeToArray('B2:B10'))->flatten()->all());
        $this->assertSame('Central / Edificio B / Piso 2 / Laboratorio 3', collect($listas->rangeToArray('D2:D10'))->flatten()->filter()->first(fn ($u) => str_ends_with($u, 'Laboratorio 3')));
        $this->assertSame('Listas!$C$2:$C$5', $libro->getSheetByName('Dispositivos')->getCell('G2')->getDataValidation()->getFormula1());
    }

    public function test_revisa_sin_guardar_y_confirma_estructura_y_dispositivos_nuevos(): void
    {
        $archivo = $this->excel(
            [['Norte', 'NOR', 'Bloque A', 'A', 'Planta baja', 0, 'Sala de servidores', 'Oficina'], ['Central', null, 'Edificio B', null, 'Piso 2', 2, 'Laboratorio 3', null]],
            [
                $this->equipo(),
                $this->equipo(['nombre' => null, 'codigo' => null, 'serie' => null, 'mac' => null, 'ubicacion' => 'Norte / Bloque A / Planta baja / Sala de servidores']),
                $this->equipo(['tipo' => 'Rack', 'modelo' => 'APC NetShelter', 'nombre' => 'RK-01', 'codigo' => null, 'serie' => null, 'mac' => null, 'capacidad' => 42]),
            ],
        );

        $revision = $this->revisar($archivo)
            ->assertOk()
            ->assertJsonPath('data.estructura.0.estado', 'nuevo')
            ->assertJsonPath('data.estructura.0.mensajes.0', 'Se crea: sede, edificio, piso, ambiente.')
            ->assertJsonPath('data.estructura.1.estado', 'existente')
            ->assertJsonPath('data.dispositivos.*.estado', ['nuevo', 'nuevo', 'nuevo'])
            ->assertJsonPath('data.resumen.errores', 0);
        $this->assertSame(0, Dispositivo::count());
        $this->assertFalse(Sede::where('nombre', 'Norte')->exists());

        $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token')])
            ->assertOk()
            ->assertJsonPath('data.resumen.dispositivos_nuevos', 3);

        $sala = Ambiente::where('nombre', 'Sala de servidores')->sole();
        $switch = Dispositivo::where('nombre', 'SW-IMP-01')->sole();
        $this->assertSame('aa:bb:cc:dd:ee:ff', $switch->direccion_mac);
        $this->assertSame('2024-03-15', $switch->fecha_adquisicion->toDateString());
        $this->assertSame(2, $switch->interfaces()->count());
        $this->assertSame(1, Dispositivo::where('ambiente_id', $sala->id)->count());
        $this->assertNotEmpty(Dispositivo::where('ambiente_id', $sala->id)->value('nombre'));
        $this->assertSame(42, Dispositivo::where('nombre', 'RK-01')->value('capacidad_rack_u'));
        $this->assertDatabaseHas('eventos_dispositivo', ['dispositivo_id' => $switch->id, 'tipo_evento' => 'alta']);
        // La revisión se usa una sola vez.
        $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token')])
            ->assertJsonValidationErrors(['token' => 'La revisión venció o no existe: suba el archivo de nuevo.']);
    }

    public function test_sin_ubicacion_el_equipo_queda_por_ubicar_en_almacen(): void
    {
        $revision = $this->revisar($this->excel([], [
            $this->equipo(['ubicacion' => null, 'estado' => null, 'nombre' => 'IGNORADO']),
            $this->equipo(['ubicacion' => null, 'estado' => 'En uso', 'codigo' => 'UPEA-2', 'serie' => 'FOC2', 'mac' => null, 'nombre' => null]),
        ]))->assertOk();

        $this->assertSame('nuevo', $revision->json('data.dispositivos.0.estado'));
        $this->assertStringEndsWith('· por ubicar', $revision->json('data.dispositivos.0.mensajes.0'));
        $this->assertSame(['Sin ubicación el equipo queda En almacén: deje el estado vacío o indique En almacén.'], $revision->json('data.dispositivos.1.mensajes'));

        $revision = $this->revisar($this->excel([], [$this->equipo(['ubicacion' => null, 'estado' => null, 'nombre' => 'IGNORADO'])]));
        $confirmada = $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token')])->assertOk();

        $equipo = Dispositivo::sole();
        $this->assertSame($equipo->id, $confirmada->json('data.dispositivos.0.dispositivo.id'));
        $confirmada->assertJsonPath('data.resumen.por_ubicar', 1);
        $this->assertNull($equipo->ambiente_id);
        $this->assertSame(Dispositivo::EN_ALMACEN, $equipo->estado);
        $this->assertSame($equipo->codigo_interno, $equipo->nombre);
    }

    public function test_muestra_los_errores_por_fila_y_no_confirma(): void
    {
        $revision = $this->revisar($this->excel(
            [['Sur', null, 'Bloque C', 'C', 'Piso 1', null, 'Depósito', 'Inexistente']],
            [
                $this->equipo(['tipo' => 'Impresora 3D']),
                $this->equipo(['modelo' => 'Cisco Nexus', 'nombre' => 'B', 'codigo' => 'B', 'serie' => 'B', 'mac' => null]),
                $this->equipo(['estado' => 'Dado de baja', 'mac' => 'zz', 'adquisicion' => '31/02/2024', 'nombre' => 'C', 'codigo' => 'C', 'serie' => 'C']),
                $this->equipo(['ubicacion' => 'Central / Edificio B / Piso 9 / Nada', 'nombre' => 'D', 'codigo' => 'D', 'serie' => 'D', 'mac' => null]),
                $this->equipo(['codigo' => 'UPEA-2']),
                $this->equipo(['tipo' => 'Rack', 'modelo' => 'APC NetShelter', 'nombre' => 'RK-X', 'codigo' => null, 'serie' => null, 'mac' => null]),
            ],
        ))->assertOk();

        $this->assertSame(['Indique el código de la nueva sede.', 'Indique el nivel del piso nuevo.', 'No existe el tipo de ambiente «Inexistente».'], $revision->json('data.estructura.0.mensajes'));
        $mensajes = $revision->json('data.dispositivos.*.mensajes');
        $this->assertSame(['No existe el tipo «Impresora 3D».'], $mensajes[0]);
        $this->assertStringStartsWith('No existe el modelo «Cisco Nexus»', $mensajes[1][0]);
        $this->assertSame(['Estado no válido: use En almacén, En uso, En mantenimiento o Averiado.', 'MAC no válida: «zz».', 'Fecha de adquisición no es una fecha válida (use DD/MM/AAAA).'], $mensajes[2]);
        $this->assertStringStartsWith('No existe la ubicación', $mensajes[3][0]);
        // La serie es única por marca, y la fila 2 no tiene marca válida.
        $this->assertSame(['El nombre se repite en la fila 2.', 'La MAC se repite en la fila 2.'], $mensajes[4]);
        $this->assertSame(['Indique la capacidad del rack, de 1 a 60 U.'], $mensajes[5]);
        $this->assertSame(7, $revision->json('data.resumen.errores'));

        $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token')])
            ->assertJsonValidationErrors(['token' => 'Hay filas con errores: corríjalas y suba el archivo de nuevo.']);
        $this->assertSame(0, Dispositivo::count());
    }

    public function test_un_codigo_patrimonial_existente_es_un_conflicto_que_se_actualiza_u_omite(): void
    {
        $existente = $this->registrarEn($this->laboratorio, ModeloDispositivo::where('nombre', 'Catalyst 2960')->sole(), [
            'nombre' => 'SW-VIEJO', 'codigo_patrimonial' => 'UPEA-1',
        ]);
        $archivo = fn () => $this->excel([], [
            $this->equipo(['nombre' => 'SW-NUEVO', 'serie' => 'NUEVA']),
            $this->equipo(['nombre' => 'SW-02', 'codigo' => 'UPEA-2', 'serie' => 'S2', 'mac' => null]),
        ]);

        $revision = $this->revisar($archivo())
            ->assertJsonPath('data.dispositivos.0.estado', 'conflicto')
            ->assertJsonPath('data.dispositivos.0.decision', 'omitir')
            ->assertJsonPath('data.dispositivos.0.dispositivo.id', $existente->id)
            ->assertJsonPath('data.dispositivos.0.cambios.0', ['columna' => 'Nombre', 'antes' => 'SW-VIEJO', 'despues' => 'SW-NUEVO'])
            ->assertJsonPath('data.dispositivos.0.cambios.*.columna', ['Nombre', 'Número de serie', 'MAC', 'Fecha de adquisición'])
            ->assertJsonPath('data.dispositivos.1.equipo.modelo', 'Cisco Catalyst 2960');
        $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token')])->assertJsonPath('data.resumen.actualizados', 0);
        $this->assertSame('SW-VIEJO', $existente->fresh()->nombre);

        $revision = $this->revisar($archivo());
        $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token'), 'decisiones' => [2 => 'actualizar']])
            ->assertJsonPath('data.resumen.actualizados', 1)
            ->assertJsonPath('data.dispositivos.1.estado', 'conflicto'); // SW-02 se creó en la confirmación anterior
        $this->assertSame('SW-NUEVO', $existente->fresh()->nombre);
        $this->assertSame('NUEVA', $existente->fresh()->numero_serie);

        // Ya está al día: no hay nada que elegir.
        $this->revisar($archivo())->assertJsonPath('data.dispositivos.0.cambios', []);
        // Uno dado de baja nunca se actualiza.
        $existente->fresh()->forceFill(['estado' => 'dado_de_baja', 'nombre' => 'SW-BAJA'])->save();
        $revision = $this->revisar($archivo())->assertJsonPath('data.dispositivos.0.cambios', []);
        $this->postJson(self::URL.'/confirmar', ['token' => $revision->json('data.token'), 'decisiones' => [2 => 'actualizar']])->assertJsonPath('data.resumen.actualizados', 0);
        $this->assertSame('SW-BAJA', $existente->fresh()->nombre);
    }

    public function test_descarga_la_planilla_con_lo_que_hay_que_corregir(): void
    {
        $revision = $this->revisar($this->excel([], [
            $this->equipo(),
            $this->equipo(['nombre' => 'SW-2', 'codigo' => '00012', 'serie' => 'S2', 'mac' => 'zz', 'estado' => 'Roto']),
        ]))->assertJsonPath('data.dispositivos.1.correcciones.0.columna', 'Estado');
        $url = self::URL.'/'.$revision->json('data.token').'/correcciones';

        $respuesta = $this->get($url)->assertOk()->assertDownload('inventario-por-corregir.xlsx');
        $ruta = tempnam(sys_get_temp_dir(), 'cor').'.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = IOFactory::load($ruta);
        $hoja = $libro->getSheetByName('Dispositivos');
        $this->assertNull($hoja->getCell('M2')->getValue());
        $this->assertStringContainsString('MAC no válida: «zz».', $hoja->getCell('M3')->getValue());
        $this->assertSame(['00012', '15/03/2024'], [$hoja->getCell('D3')->getValue(), $hoja->getCell('J3')->getValue()]);
        $this->assertSame('F8B4B4', $hoja->getStyle('F3')->getFill()->getStartColor()->getRGB());

        // Corregida ahí mismo, se sube y pasa.
        $hoja->setCellValue('F3', null)->setCellValue('G3', 'En uso');
        (new Xlsx($libro))->save($ruta);
        $this->revisar(new UploadedFile($ruta, 'corregido.xlsx', null, null, true))->assertJsonPath('data.resumen.errores', 0)->assertJsonPath('data.resumen.dispositivos_nuevos', 2);

        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->getJson($url)->assertJsonValidationErrors('token');
    }

    public function test_acepta_csv_con_punto_y_coma(): void
    {
        $csv = implode("\n", [
            implode(';', array_values(LectorPlanilla::DISPOSITIVOS)),
            implode(';', array_map(fn ($v) => (string) $v, $this->equipo())),
        ]);
        $ruta = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($ruta, $csv);

        $this->revisar(new UploadedFile($ruta, 'equipos.csv', 'text/csv', null, true))
            ->assertOk()
            ->assertJsonPath('data.dispositivos.0.estado', 'nuevo');
    }

    public function test_respeta_el_ambito_y_el_permiso(): void
    {
        $otro = $this->ambiente('Oficina 1', 3);
        $this->actingAs($this->conRegistro('ambiente', $otro->id));
        $this->revisar($this->excel([], [$this->equipo()]))
            ->assertJsonPath('data.dispositivos.0.mensajes', ['No tiene permiso de importación en esa ubicación.']);
        $this->revisar($this->excel([['Oeste', 'OES', 'Bloque D', 'D', 'Piso 1', 1, 'Aula', 'Oficina']]))
            ->assertJsonPath('data.estructura.0.mensajes', ['No tiene permiso para crear sedes.']);

        $this->actingAs($this->conRol(self::OPERADOR));
        $this->get(self::URL.'/plantilla')->assertForbidden();
        $this->revisar($this->excel([], [$this->equipo()]))->assertForbidden();
    }
}
