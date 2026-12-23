<?php

namespace App\Modulos\Catalogo\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Catalogo\Solicitudes\GuardarConvencionSolicitud;
use App\Modulos\Catalogo\Solicitudes\ProponerNombreSolicitud;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class NomenclaturaControlador extends Controller
{
    public function __construct(private ServicioNomenclatura $servicio) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', ConvencionNombre::class);

        return $this->convenciones();
    }

    public function update(GuardarConvencionSolicitud $solicitud, string $objetivo): JsonResponse
    {
        $this->servicio->guardar($objetivo, $solicitud->validated('patron'));

        return $this->convenciones();
    }

    /** ?tipo_id o ?objetivo=cable, y ?ambiente_id */
    public function propuesta(ProponerNombreSolicitud $solicitud): JsonResponse
    {
        $ambiente = Ambiente::findOrFail($solicitud->integer('ambiente_id'));
        Gate::authorize('view', $ambiente);

        $esCable = $solicitud->validated('objetivo') === 'cable';
        $tipo = $esCable ? null : TipoDispositivo::findOrFail($solicitud->integer('tipo_id'));
        $objetivo = $tipo ? $this->servicio->objetivoDe($tipo) : 'cable';

        return response()->json(['data' => [
            'objetivo' => $objetivo,
            'nombre' => $this->servicio->proponer($objetivo, $ambiente, $tipo),
        ]]);
    }

    private function convenciones(): JsonResponse
    {
        return response()->json([
            'data' => $this->servicio->convenciones(),
            'variables' => collect(ConvencionNombre::VARIABLES)
                ->map(fn (array $v, string $nombre) => ['nombre' => $nombre, 'descripcion' => $v[0], 'ejemplo' => $v[1]])
                ->values(),
        ]);
    }
}
