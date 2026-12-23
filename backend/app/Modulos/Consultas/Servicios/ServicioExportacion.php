<?php

namespace App\Modulos\Consultas\Servicios;

use App\Compartido\Fechas;
use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga un reporte o una lista filtrada en Excel, CSV, PDF u hoja para imprimir, y lo deja en la auditoría (RF-30, RNF-04). */
class ServicioExportacion
{
    /** Formato → tipo de contenido y filas que admite. */
    private const FORMATOS = [
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 20000],
        'csv' => ['text/csv; charset=UTF-8', 100000],
        'pdf' => ['application/pdf', 1000],
        // Hoja que el navegador abre en otra pestaña y manda a la impresora.
        'html' => ['text/html; charset=UTF-8', 5000],
    ];

    /** Celdas que caben en un PDF: con 6 columnas, 1000 filas. Más de eso agota la memoria del servidor. */
    private const CELDAS_PDF = 6000;

    public function __construct(private ServicioAuditoria $auditoria) {}

    /**
     * @param  array<string, string>  $filtros  nombre del filtro → valor elegido
     * @param  list<Hoja>  $hojas  en CSV va solo la primera
     */
    public function descargar(Request $request, string $titulo, array $filtros, array $hojas): StreamedResponse
    {
        $formato = $request->validate(
            ['formato' => ['required', Rule::in(array_keys(self::FORMATOS))]],
            ['formato.*' => 'Elija Excel, CSV, PDF o imprimir.'],
        )['formato'];
        [$mime, $limite] = self::FORMATOS[$formato];
        $hojas = $formato === 'csv' ? [$hojas[0]] : $hojas;
        $filas = max(array_map(fn (Hoja $h) => $h->cantidad, $hojas));
        if ($formato === 'pdf') {
            $columnas = max(array_map(fn (Hoja $h) => count(array_diff($h->columnas, $h->ocultasEnPdf)), $hojas));
            $limite = min($limite, intdiv(self::CELDAS_PDF, $columnas));
        }
        if ($filas > $limite) {
            throw ValidationException::withMessages(['formato' => $formato === 'pdf'
                ? "Son {$filas} filas y el PDF admite {$limite}: use Excel o agregue filtros."
                : "Son {$filas} filas y se admiten {$limite}: agregue filtros."]);
        }

        // El archivo se arma antes de responder: si falla, se ve el error y no queda como exportado.
        $archivo = tmpfile();
        match ($formato) {
            'xlsx' => $this->excel($archivo, $titulo, $filtros, $hojas, $request),
            'csv' => $this->csv($archivo, $hojas[0]),
            'pdf' => fwrite($archivo, $this->pdf($titulo, $filtros, $hojas, $request)),
            'html' => fwrite($archivo, $this->hoja($titulo, $filtros, $hojas, $request, impresion: true)),
        };
        $this->auditoria->registrar('exportacion', nuevos: ['reporte' => $titulo, 'formato' => $formato, 'filas' => $hojas[0]->cantidad, 'filtros' => $filtros ?: null]);

        return response()->streamDownload(function () use ($archivo) {
            rewind($archivo);
            fpassthru($archivo);
        }, Str::slug($titulo).'-'.Fechas::hoy()->format('Y-m-d').".{$formato}", ['Content-Type' => $mime]);
    }

    /** @param  resource  $archivo */
    private function excel($archivo, string $titulo, array $filtros, array $hojas, Request $request): void
    {
        $libro = new Spreadsheet;
        $libro->removeSheetByIndex(0);
        foreach ($hojas as $h) {
            $hoja = $libro->createSheet()->setTitle($h->titulo);
            $ultima = Coordinate::stringFromColumnIndex(count($h->columnas));
            $hoja->setCellValueExplicit('A1', count($hojas) > 1 ? "{$titulo} · {$h->titulo}" : $titulo, DataType::TYPE_STRING);
            $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $hoja->setCellValueExplicit('A2', $this->pie($filtros, $request), DataType::TYPE_STRING);
            $hoja->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('666666');
            $hoja->fromArray($h->columnas, startCell: 'A4');
            $hoja->getStyle("A4:{$ultima}4")->getFont()->setBold(true);
            $hoja->getStyle("A4:{$ultima}4")->getFill()->setFillType('solid')->getStartColor()->setRGB('D9E2F3');
            $fila = 5;
            foreach (($h->filas)() as $valores) {
                foreach (array_values($valores) as $c => $valor) {
                    if ($valor !== null && $valor !== '') {
                        // Los textos siempre como texto: ni fórmulas ni códigos convertidos en número.
                        $hoja->setCellValueExplicit([$c + 1, $fila], $valor, is_string($valor) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                    }
                }
                $fila++;
            }
            foreach ($h->columnas as $c => $columna) {
                $hoja->getColumnDimensionByColumn($c + 1)->setWidth(in_array($columna, $h->ancha, true) ? 34 : 18);
            }
            $hoja->freezePane('A5');
            $hoja->setAutoFilter("A4:{$ultima}".max($fila - 1, 4));
        }
        $libro->setActiveSheetIndex(0);
        (new Xlsx($libro))->save($archivo);
        $libro->disconnectWorksheets();
    }

    /** Con punto y coma y marca UTF-8: Excel en español lo abre con sus columnas y tildes. @param  resource  $archivo */
    private function csv($archivo, Hoja $hoja): void
    {
        fwrite($archivo, "\u{FEFF}");
        fputcsv($archivo, $hoja->columnas, ';', escape: '');
        foreach (($hoja->filas)() as $fila) {
            // Un texto que empieza como fórmula no debe ejecutarse al abrir el archivo.
            fputcsv($archivo, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'{$v}" : $v, $fila), ';', escape: '');
        }
    }

    private function pdf(string $titulo, array $filtros, array $hojas, Request $request): string
    {
        set_time_limit(120);
        // Las librerías son de solo lectura en el servidor: las medidas de las letras se guardan aparte.
        File::ensureDirectoryExists($letras = storage_path('framework/cache/pdf'));
        $pdf = new Dompdf(['defaultPaperSize' => 'letter', 'defaultPaperOrientation' => 'landscape', 'defaultFont' => 'DejaVu Sans', 'fontCache' => $letras]);
        $pdf->loadHtml($this->hoja($titulo, $filtros, $hojas, $request));
        $pdf->render();
        $pdf->addInfo('Title', $titulo);
        $hoja = $pdf->getCanvas();
        $hoja->page_text($hoja->get_width() - 100, $hoja->get_height() - 28, 'Página {PAGE_NUM} de {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.42, 0.45, 0.5]);

        return $pdf->output();
    }

    /** La misma hoja para el PDF y para la impresora. */
    private function hoja(string $titulo, array $filtros, array $hojas, Request $request, bool $impresion = false): string
    {
        return view('exportacion', [
            'titulo' => $titulo,
            'impresion' => $impresion,
            'pie' => $this->pie($filtros, $request),
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('images/utic.png'))),
            'hojas' => array_map(function (Hoja $h) {
                $visibles = array_keys(array_diff($h->columnas, $h->ocultasEnPdf));
                $filas = [];
                foreach (($h->filas)() as $fila) {
                    $filas[] = array_map(fn (int $c) => $fila[$c], $visibles);
                }

                return ['titulo' => $h->titulo, 'columnas' => array_map(fn (int $c) => $h->columnas[$c], $visibles), 'filas' => $filas];
            }, $hojas),
        ])->render();
    }

    /** «Estado: En uso · Generado en NAUTIC por Ana el 18/12/2026 17:05» */
    private function pie(array $filtros, Request $request): string
    {
        $textos = array_map(fn ($nombre, $valor) => "{$nombre}: {$valor}", array_keys($filtros), $filtros);

        return implode(' · ', [...$textos, "Generado en NAUTIC por {$request->user()->nombre} el ".Fechas::texto(now())]);
    }
}
