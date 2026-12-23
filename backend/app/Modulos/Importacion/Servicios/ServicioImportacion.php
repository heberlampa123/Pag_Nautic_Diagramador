<?php

namespace App\Modulos\Importacion\Servicios;

use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ServicioDispositivos;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Importación de estructura física y dispositivos desde Excel o CSV (RF-13, CU-06):
 * plantilla con listas, revisión sin guardar nada y confirmación de todo o nada.
 */
class ServicioImportacion
{
    private const FILAS_PLANTILLA = 500;

    public function __construct(
        private LectorPlanilla $lector,
        private ServicioInfraestructura $infraestructura,
        private ServicioDispositivos $dispositivos,
        private ServicioNomenclatura $nomenclatura,
        private ServicioAccesoInfraestructura $acceso,
        private ServicioAuditoria $auditoria,
    ) {}

    /** Hojas Dispositivos y Estructura, con listas de tipos, modelos, estados y ubicaciones válidos, y un ejemplo lleno (D10.2). */
    public function plantilla(Usuario $usuario): Spreadsheet
    {
        $libro = new Spreadsheet;
        $dispositivos = $libro->getActiveSheet()->setTitle('Dispositivos');
        $estructura = $libro->createSheet()->setTitle('Estructura');
        $ejemplo = $libro->createSheet()->setTitle(LectorPlanilla::EJEMPLO);
        $listas = $libro->createSheet()->setTitle('Listas');

        $ubicaciones = $this->acceso->filtrarVisibles(Ambiente::query(), $usuario, Ambiente::NIVEL)
            ->whereNull('ambientes.dado_de_baja_en')
            ->with('piso.edificio.sede')
            ->get()
            ->map(fn (Ambiente $a) => implode(' / ', [$a->piso->edificio->sede->nombre, $a->piso->edificio->nombre, $a->piso->nombre, $a->nombre]))
            ->sort()->values()->all();
        $columnas = [
            'A' => ['Tipos', TipoDispositivo::orderBy('nombre')->pluck('nombre')->all()],
            'B' => ['Modelos', ModeloDispositivo::with('fabricante')->get()->map(fn ($m) => "{$m->fabricante->nombre} {$m->nombre}")->sort()->values()->all()],
            'C' => ['Estados', array_map(fn ($e) => Dispositivo::ETIQUETAS_ESTADO[$e], Dispositivo::ESTADOS_ALTA)],
            'D' => ['Ubicaciones', $ubicaciones],
            'E' => ['Tipos de ambiente', TipoAmbiente::where('nombre', '!=', TipoAmbiente::AREAS_COMUNES)->orderBy('nombre')->pluck('nombre')->all()],
        ];
        foreach ($columnas as $columna => [$titulo, $valores]) {
            $listas->setCellValue("{$columna}1", $titulo);
            foreach ($valores as $i => $valor) {
                $listas->setCellValueExplicit($columna.($i + 2), $valor, 's');
            }
        }
        $listas->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        $this->encabezados($estructura, LectorPlanilla::ESTRUCTURA);
        $this->encabezados($dispositivos, LectorPlanilla::DISPOSITIVOS);
        $this->lista($estructura, 'H', 'E', count($columnas['E'][1]), true);
        $this->lista($dispositivos, 'A', 'A', count($columnas['A'][1]), true);
        $this->lista($dispositivos, 'B', 'B', count($columnas['B'][1]), true);
        $this->lista($dispositivos, 'G', 'C', count($columnas['C'][1]), true);
        // Admite ubicaciones nuevas, escritas en la hoja Estructura.
        $this->lista($dispositivos, 'H', 'D', count($ubicaciones), false);
        // Códigos y series como texto: Excel les quitaría los ceros del inicio.
        $dispositivos->getStyle('D2:F'.(self::FILAS_PLANTILLA + 1))->getNumberFormat()->setFormatCode('@');
        $this->ejemplo($ejemplo, collect($ubicaciones)->first(fn ($u) => ! str_ends_with($u, ' / '.TipoAmbiente::AREAS_COMUNES), 'Sede Central / Edificio A / Piso 1 / Aula 101'));
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    /** Filas llenas y qué va en cada columna. Con modelos del catálogo, para que se puedan copiar tal cual. */
    private function ejemplo(Worksheet $hoja, string $ubicacion): void
    {
        $modelos = ModeloDispositivo::with('fabricante', 'tipo')->whereHas('tipo', fn ($t) => $t->where('es_pasivo', false)->where('es_rack', false))->orderBy('id')->limit(2)->get();
        $equipo = fn (int $i) => [$modelos[$i]->tipo->nombre ?? 'Switch', isset($modelos[$i]) ? "{$modelos[$i]->fabricante->nombre} {$modelos[$i]->nombre}" : 'Cisco Catalyst 2960'];
        $filas = [
            ['Ejemplo: esta hoja no se importa. Llene las hojas «Dispositivos» y «Estructura».'],
            [],
            ['Hoja Dispositivos: una fila por equipo'],
            array_values(LectorPlanilla::DISPOSITIVOS),
            [...$equipo(0), 'EQUIPO-01', 'UPEA-0001', 'ABC12345', 'AA:BB:CC:DD:EE:01', 'En uso', $ubicacion, null, '15/03/2026', 'Proveedor S.R.L.', '15/03/2029'],
            [...$equipo(min(1, max($modelos->count() - 1, 0))), null, 'UPEA-0002', 'ABC12346', null, null, null, null, null, null, null],
            ['La segunda fila no tiene ubicación: queda en almacén, por ubicar, y toma su nombre al colocarla en la Topología física.'],
            [],
            ['Hoja Estructura: solo para lugares que todavía no existen'],
            array_values(LectorPlanilla::ESTRUCTURA),
            ['Sede Nueva', 'SN', 'Edificio B', 'B', 'Planta baja', '0', 'Aula 001', 'Aula'],
            ['En la hoja Dispositivos ese lugar se escribe: Sede Nueva / Edificio B / Planta baja / Aula 001'],
            [],
            ['Qué va en cada columna'],
            ['Tipo y Modelo', 'Obligatorios. Se eligen de la lista; el modelo lleva su marca adelante.'],
            ['Nombre', 'Opcional. Vacío, el sistema lo propone según la nomenclatura.'],
            ['Código patrimonial', 'Opcional. Si ya está registrado, al revisar se elige mantener o actualizar ese equipo.'],
            ['Estado', 'Obligatorio si hay ubicación.'],
            ['Ubicación', 'Sede / Edificio / Piso / Ambiente, separados con barra.'],
            ['Capacidad U', 'Solo para racks: de 1 a 60.'],
            ['Fechas', 'DD/MM/AAAA.'],
            ['Nivel', 'Número del piso: 0 es la planta baja, 1 el primer piso, -1 el sótano.'],
        ];
        foreach ($filas as $f => $valores) {
            foreach ($valores as $c => $valor) {
                if ($valor !== null) {
                    $hoja->setCellValueExplicit([$c + 1, $f + 1], $valor, DataType::TYPE_STRING);
                }
            }
        }
        foreach (['A1', 'A3', 'A9', 'A14', 'A15:A22'] as $titulo) {
            $hoja->getStyle($titulo)->getFont()->setBold(true);
        }
        foreach (['A4:L4', 'A10:H10'] as $encabezado) {
            $this->resaltar($hoja, $encabezado, 'D9E2F3');
        }
        foreach (range('A', 'L') as $columna) {
            $hoja->getColumnDimension($columna)->setWidth(22);
        }
    }

    /** La misma planilla con lo que hay que corregir marcado: se corrige ahí y se vuelve a subir. */
    public function correcciones(string $token, Usuario $usuario): array
    {
        $guardado = $this->guardado($token, $usuario);
        $revision = $this->analizar($guardado['hojas'], $usuario, false, []);
        $libro = $this->plantilla($usuario);
        $primera = null;
        foreach (['Dispositivos' => LectorPlanilla::DISPOSITIVOS, 'Estructura' => LectorPlanilla::ESTRUCTURA] as $titulo => $campos) {
            $hoja = $libro->getSheetByName($titulo);
            $columnas = array_flip(array_keys($campos));
            $motivo = count($campos) + 1;
            $hoja->setCellValue([$motivo, 1], 'Qué corregir');
            $hoja->getColumnDimensionByColumn($motivo)->setWidth(70);
            $ultima = 1;
            foreach ($guardado['hojas'][strtolower($titulo)] as $i => ['fila' => $fila, 'datos' => $datos]) {
                // En su misma fila; si el archivo tenía dos hojas del mismo tipo, a continuación.
                $fila = $ultima = max($fila, $ultima + 1);
                foreach ($datos as $campo => $valor) {
                    if ($valor !== null) {
                        $valor = in_array($campo, LectorPlanilla::FECHAS, true) ? preg_replace('/^(\d{4})-(\d\d)-(\d\d)$/', '$3/$2/$1', $valor) : $valor;
                        $hoja->setCellValueExplicit([$columnas[$campo] + 1, $fila], $valor, DataType::TYPE_STRING);
                    }
                }
                $errores = $revision[strtolower($titulo)][$i]['correcciones'] ?? [];
                if ($errores === []) {
                    continue;
                }
                $primera ??= $titulo;
                foreach ($errores as $error) {
                    $this->resaltar($hoja, Coordinate::stringFromColumnIndex($columnas[$error['campo']] + 1).$fila, 'F8B4B4');
                }
                $celda = Coordinate::stringFromColumnIndex($motivo).$fila;
                $hoja->setCellValueExplicit($celda, implode("\n", array_column($errores, 'texto')), DataType::TYPE_STRING);
                $hoja->getStyle($celda)->getAlignment()->setWrapText(true);
                $hoja->getStyle($celda)->getFont()->getColor()->setRGB('B91C1C');
            }
            $hoja->getStyle([$motivo, 1])->getFont()->setBold(true);
        }
        $libro->setActiveSheetIndexByName($primera ?? 'Dispositivos');

        return [$libro, pathinfo($guardado['archivo'], PATHINFO_FILENAME).'-por-corregir.xlsx'];
    }

    /** La revisión de este usuario, mientras no venza. */
    private function guardado(string $token, Usuario $usuario): array
    {
        $guardado = Cache::get("importacion:{$token}");
        if (! $guardado || $guardado['usuario_id'] !== $usuario->id) {
            throw ValidationException::withMessages(['token' => 'La revisión venció o no existe: suba el archivo de nuevo.']);
        }

        return $guardado;
    }

    /** Lee y revisa sin guardar nada. La revisión se conserva 2 horas para confirmarla. */
    public function revisar(UploadedFile $archivo, Usuario $usuario): array
    {
        $hojas = $this->lector->leer($archivo->getRealPath(), $archivo->getClientOriginalExtension());
        $token = (string) Str::uuid();
        Cache::put("importacion:{$token}", ['usuario_id' => $usuario->id, 'hojas' => $hojas, 'archivo' => $archivo->getClientOriginalName()], now()->addHours(2));

        return ['token' => $token] + $this->analizar($hojas, $usuario, false, []);
    }

    /**
     * Vuelve a revisar con los datos actuales y, si no hay errores, guarda todo en una transacción.
     *
     * @param  array<int, string>  $decisiones  fila => actualizar|omitir
     */
    public function confirmar(string $token, array $decisiones, Usuario $usuario): array
    {
        $guardado = $this->guardado($token, $usuario);
        $revision = $this->analizar($guardado['hojas'], $usuario, false, $decisiones);
        if ($revision['resumen']['errores'] > 0) {
            throw ValidationException::withMessages(['token' => 'Hay filas con errores: corríjalas y suba el archivo de nuevo.']);
        }

        $resultado = DB::transaction(fn () => $this->analizar($guardado['hojas'], $usuario, true, $decisiones));
        Cache::forget("importacion:{$token}");
        $this->auditoria->registrar('importacion', nuevos: ['archivo' => $guardado['archivo'] ?? null] + $resultado['resumen']);

        return $resultado;
    }

    private function analizar(array $hojas, Usuario $usuario, bool $aplicar, array $decisiones): array
    {
        return (new AnalisisImportacion($usuario, $aplicar, $decisiones, $this->infraestructura, $this->dispositivos, $this->nomenclatura))->ejecutar($hojas);
    }

    private function encabezados(Worksheet $hoja, array $campos): void
    {
        $hoja->fromArray([array_map(fn ($campo, $titulo) => $titulo.(in_array($campo, LectorPlanilla::OBLIGATORIAS, true) ? ' *' : ''), array_keys($campos), $campos)]);
        $ultima = chr(ord('A') + count($campos) - 1);
        $hoja->getStyle("A1:{$ultima}1")->getFont()->setBold(true);
        $this->resaltar($hoja, "A1:{$ultima}1", 'D9E2F3');
        $hoja->freezePane('A2');
        foreach (range('A', $ultima) as $columna) {
            $hoja->getColumnDimension($columna)->setWidth(22);
        }
    }

    private function resaltar(Worksheet $hoja, string $celdas, string $color): void
    {
        $hoja->getStyle($celdas)->getFill()->setFillType('solid')->getStartColor()->setRGB($color);
    }

    /** Lista desplegable desde la hoja Listas; si no es estricta, admite otros valores. */
    private function lista(Worksheet $hoja, string $columna, string $origen, int $cantidad, bool $estricta): void
    {
        $validacion = new DataValidation;
        $validacion->setType(DataValidation::TYPE_LIST)
            ->setShowDropDown(true)
            ->setAllowBlank(true)
            ->setShowErrorMessage($estricta)
            ->setErrorTitle('Valor no válido')
            ->setError('Elija un valor de la lista.')
            ->setFormula1('Listas!$'.$origen.'$2:$'.$origen.'$'.max($cantidad + 1, 2))
            ->setSqref("{$columna}2:{$columna}".(self::FILAS_PLANTILLA + 1));
        $hoja->setDataValidation("{$columna}2:{$columna}".(self::FILAS_PLANTILLA + 1), $validacion);
    }
}
