<?php

namespace App\Modulos\Consultas\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Consultas\Reportes\Reporte;
use App\Modulos\Consultas\Reportes\ReporteGarantias;
use App\Modulos\Consultas\Reportes\ReporteInventario;
use App\Modulos\Consultas\Reportes\ReporteMovimientos;
use App\Modulos\Consultas\Reportes\ReportePuertos;
use App\Modulos\Consultas\Reportes\ReporteRedes;
use App\Modulos\Consultas\Servicios\ServicioExportacion;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reportes (RF-28, RF-29, RF-41, RF-44) sobre lo que el usuario puede ver, y su exportación (RF-30). */
class ReporteControlador extends Controller
{
    public const REPORTES = [
        'inventario' => ReporteInventario::class,
        'puertos' => ReportePuertos::class,
        'redes' => ReporteRedes::class,
        'movimientos' => ReporteMovimientos::class,
        'garantias' => ReporteGarantias::class,
    ];

    public function ver(Request $request, string $reporte): JsonResponse
    {
        return response()->json($this->reporte($reporte)->datos($request));
    }

    public function exportar(Request $request, string $reporte, ServicioExportacion $exportacion): StreamedResponse
    {
        $r = $this->reporte($reporte);

        return $exportacion->descargar($request, $r->titulo(), $r->filtros($request), $r->hojas($request));
    }

    private function reporte(string $nombre): Reporte
    {
        Gate::authorize('viewAny', Dispositivo::class);

        return app(self::REPORTES[$nombre]);
    }
}
