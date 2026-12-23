<?php

namespace App\Modulos\Importacion\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Importacion\Servicios\ServicioImportacion;
use App\Modulos\Importacion\Solicitudes\ConfirmarImportacionSolicitud;
use App\Modulos\Importacion\Solicitudes\RevisarImportacionSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importación desde Excel o CSV (RF-13): plantilla, revisión y confirmación.
 */
class ImportacionControlador extends Controller
{
    public function __construct(private ServicioImportacion $servicio) {}

    public function plantilla(Request $request): StreamedResponse
    {
        abort_unless($request->user()->tienePermiso('importacion.ejecutar'), 403);

        return $this->descargar($this->servicio->plantilla($request->user()), 'plantilla_importacion.xlsx');
    }

    public function correcciones(Request $request, string $token): StreamedResponse
    {
        abort_unless($request->user()->tienePermiso('importacion.ejecutar'), 403);

        return $this->descargar(...$this->servicio->correcciones($token, $request->user()));
    }

    private function descargar(Spreadsheet $libro, string $nombre): StreamedResponse
    {
        return response()->streamDownload(
            fn () => (new Xlsx($libro))->save('php://output'),
            $nombre,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function revisar(RevisarImportacionSolicitud $solicitud): JsonResponse
    {
        return response()->json(['data' => $this->servicio->revisar($solicitud->file('archivo'), $solicitud->user())]);
    }

    public function confirmar(ConfirmarImportacionSolicitud $solicitud): JsonResponse
    {
        return response()->json(['data' => $this->servicio->confirmar(
            $solicitud->string('token')->value(),
            $solicitud->input('decisiones', []),
            $solicitud->user(),
        )]);
    }
}
