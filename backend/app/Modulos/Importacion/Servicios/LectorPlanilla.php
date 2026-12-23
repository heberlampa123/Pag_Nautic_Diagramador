<?php

namespace App\Modulos\Importacion\Servicios;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lee la plantilla (Excel) o un CSV y devuelve sus filas con los campos por nombre.
 * Las columnas se reconocen por su encabezado, sin importar mayúsculas ni tildes.
 */
class LectorPlanilla
{
    public const MAXIMO_FILAS = 2000;

    /** campo => encabezado de la plantilla */
    public const ESTRUCTURA = [
        'sede' => 'Sede', 'codigo_sede' => 'Código de sede', 'edificio' => 'Edificio', 'codigo_edificio' => 'Código de edificio',
        'piso' => 'Piso', 'nivel' => 'Nivel', 'ambiente' => 'Ambiente', 'tipo_ambiente' => 'Tipo de ambiente',
    ];

    public const DISPOSITIVOS = [
        'tipo' => 'Tipo', 'modelo' => 'Modelo', 'nombre' => 'Nombre', 'codigo_patrimonial' => 'Código patrimonial',
        'numero_serie' => 'Número de serie', 'direccion_mac' => 'MAC', 'estado' => 'Estado', 'ubicacion' => 'Ubicación',
        'capacidad_rack_u' => 'Capacidad U (racks)', 'fecha_adquisicion' => 'Fecha de adquisición', 'proveedor' => 'Proveedor',
        'garantia_hasta' => 'Garantía hasta',
    ];

    /** Llevan asterisco en la plantilla. */
    public const OBLIGATORIAS = ['sede', 'edificio', 'piso', 'ambiente', 'tipo', 'modelo'];

    /** Hoja de la plantilla que solo muestra cómo llenarla. */
    public const EJEMPLO = 'Ejemplo';

    public const FECHAS = ['fecha_adquisicion', 'garantia_hasta'];

    /**
     * @return array{estructura: list<array{fila: int, datos: array<string, string|null>}>, dispositivos: list<array{fila: int, datos: array<string, string|null>}>}
     */
    public function leer(string $ruta, string $extension): array
    {
        $lector = IOFactory::createReader(strtolower($extension) === 'csv' ? 'Csv' : 'Xlsx');
        if ($lector instanceof Csv) {
            $lector->setInputEncoding(Csv::GUESS_ENCODING);
        }
        $lector->setReadDataOnly(true);
        $libro = $lector->load($ruta);

        $hojas = ['estructura' => [], 'dispositivos' => []];
        foreach ($libro->getAllSheets() as $hoja) {
            [$tipo, $filas] = $hoja->getTitle() === self::EJEMPLO ? [null, []] : $this->leerHoja($hoja);
            if ($tipo) {
                $hojas[$tipo] = [...$hojas[$tipo], ...$filas];
            }
        }
        if ($hojas['estructura'] === [] && $hojas['dispositivos'] === []) {
            throw ValidationException::withMessages(['archivo' => 'No se encontraron filas: use la plantilla y no cambie sus encabezados.']);
        }
        if (count($hojas['estructura']) + count($hojas['dispositivos']) > self::MAXIMO_FILAS) {
            throw ValidationException::withMessages(['archivo' => 'Se admiten hasta '.self::MAXIMO_FILAS.' filas por archivo.']);
        }

        return $hojas;
    }

    /** La hoja es de dispositivos si tiene la columna Modelo, y de estructura si tiene Ambiente. */
    private function leerHoja(Worksheet $hoja): array
    {
        $filas = $hoja->toArray(null, true, false, false);
        $encabezados = array_map(fn ($e) => $this->normalizar((string) $e), array_shift($filas) ?? []);
        $tipo = match (true) {
            in_array('modelo', $encabezados, true) => 'dispositivos',
            in_array('ambiente', $encabezados, true) => 'estructura',
            default => null,
        };
        if (! $tipo) {
            return [null, []];
        }

        $campos = $tipo === 'dispositivos' ? self::DISPOSITIVOS : self::ESTRUCTURA;
        $columnas = [];
        foreach ($campos as $campo => $titulo) {
            $columnas[$campo] = array_search($this->normalizar($titulo), $encabezados, true);
        }

        $resultado = [];
        foreach ($filas as $i => $fila) {
            $datos = [];
            foreach ($columnas as $campo => $columna) {
                $datos[$campo] = $columna === false ? null : $this->valor($fila[$columna] ?? null, in_array($campo, self::FECHAS, true));
            }
            if (array_filter($datos, fn ($v) => $v !== null) !== []) {
                $resultado[] = ['fila' => $i + 2, 'datos' => $datos];
            }
        }

        return [$tipo, $resultado];
    }

    /** Texto recortado o null; las fechas de Excel (números) pasan a AAAA-MM-DD. */
    private function valor(mixed $valor, bool $esFecha): ?string
    {
        if ($valor === null || trim((string) $valor) === '') {
            return null;
        }
        if ($esFecha && is_numeric($valor)) {
            return Date::excelToDateTimeObject((float) $valor)->format('Y-m-d');
        }
        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (int) $valor;
        }

        return trim((string) $valor);
    }

    public function normalizar(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->replace('*', '')->squish()->value();
    }
}
