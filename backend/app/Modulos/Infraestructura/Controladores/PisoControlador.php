<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Recursos\LugarRecurso;
use App\Modulos\Infraestructura\Solicitudes\GuardarPisoSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PisoControlador extends ControladorLugar
{
    protected function parametro(): string
    {
        return 'piso';
    }

    public function index(Request $request, Edificio $edificio): AnonymousResourceCollection
    {
        Gate::authorize('view', $edificio);

        return $this->listar($edificio->pisos()->orderBy('nivel')->getQuery(), $request, Piso::NIVEL);
    }

    public function store(GuardarPisoSolicitud $solicitud, Edificio $edificio): JsonResponse
    {
        $piso = $this->servicio->crearPiso($edificio, $solicitud->validated());

        return (new LugarRecurso($this->conConteo($piso)))->conRuta()->response()->setStatusCode(201);
    }

    public function update(GuardarPisoSolicitud $solicitud, Piso $piso): LugarRecurso
    {
        $this->servicio->actualizar($piso, $solicitud->validated());

        return (new LugarRecurso($this->conConteo($piso)))->conRuta();
    }
}
