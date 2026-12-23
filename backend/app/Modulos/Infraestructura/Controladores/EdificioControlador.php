<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Recursos\LugarRecurso;
use App\Modulos\Infraestructura\Solicitudes\GuardarEdificioSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class EdificioControlador extends ControladorLugar
{
    protected function parametro(): string
    {
        return 'edificio';
    }

    public function index(Request $request, Sede $sede): AnonymousResourceCollection
    {
        Gate::authorize('view', $sede);

        return $this->listar($sede->edificios()->orderBy('nombre')->getQuery(), $request, Edificio::NIVEL);
    }

    public function store(GuardarEdificioSolicitud $solicitud, Sede $sede): JsonResponse
    {
        $edificio = $this->servicio->crearEdificio($sede, $solicitud->validated());

        return (new LugarRecurso($this->conConteo($edificio)))->conRuta()->response()->setStatusCode(201);
    }

    public function update(GuardarEdificioSolicitud $solicitud, Edificio $edificio): LugarRecurso
    {
        $this->servicio->actualizar($edificio, $solicitud->validated());

        return (new LugarRecurso($this->conConteo($edificio)))->conRuta();
    }
}
