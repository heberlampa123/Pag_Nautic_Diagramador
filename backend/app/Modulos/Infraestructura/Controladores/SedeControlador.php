<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Recursos\LugarRecurso;
use App\Modulos\Infraestructura\Solicitudes\GuardarSedeSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SedeControlador extends ControladorLugar
{
    protected function parametro(): string
    {
        return 'sede';
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Sede::class);

        return $this->listar(Sede::query()->orderBy('nombre'), $request, Sede::NIVEL);
    }

    public function store(GuardarSedeSolicitud $solicitud): JsonResponse
    {
        $sede = $this->servicio->crearSede($solicitud->validated());

        return (new LugarRecurso($this->conConteo($sede)))->conRuta()->response()->setStatusCode(201);
    }

    public function update(GuardarSedeSolicitud $solicitud, Sede $sede): LugarRecurso
    {
        $this->servicio->actualizar($sede, $solicitud->validated());

        return (new LugarRecurso($this->conConteo($sede)))->conRuta();
    }
}
