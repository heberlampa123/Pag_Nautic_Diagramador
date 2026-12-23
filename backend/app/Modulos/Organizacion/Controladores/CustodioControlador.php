<?php

namespace App\Modulos\Organizacion\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Recursos\CustodioRecurso;
use App\Modulos\Organizacion\Servicios\ServicioOrganizacion;
use App\Modulos\Organizacion\Solicitudes\GuardarCustodioSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CustodioControlador extends Controller
{
    public function __construct(private ServicioOrganizacion $servicio) {}

    /** ?buscar, ?unidad_id, ?edificio_id (su unidad ocupa ambientes ahí), ?estado=activos|inactivos, ?por_pagina (máx. 100) */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Custodio::class);

        $custodios = Custodio::query()
            ->with('unidad')
            ->withCount('equipos')
            ->when($request->string('buscar')->trim()->value(), fn ($q, $texto) => $q->where(fn ($q) => $q
                ->whereLike('nombre_completo', "%{$texto}%")
                ->orWhereLike('cargo', "%{$texto}%")))
            ->when($request->integer('unidad_id'), fn ($q, $id) => $q->where('unidad_organizacional_id', $id))
            ->when($request->integer('edificio_id'), fn ($q, $id) => $q->whereHas('unidad.ambientes.piso', fn ($q) => $q->where('edificio_id', $id)))
            ->when($request->query('estado') === 'activos', fn ($q) => $q->where('activo', true))
            ->when($request->query('estado') === 'inactivos', fn ($q) => $q->where('activo', false))
            ->orderBy('nombre_completo')
            ->paginate(min(max($request->integer('por_pagina', 15), 1), 100))
            ->withQueryString();

        return CustodioRecurso::collection($custodios);
    }

    public function show(Custodio $custodio): CustodioRecurso
    {
        Gate::authorize('viewAny', Custodio::class);

        return new CustodioRecurso($custodio->load('unidad')->loadCount('equipos'));
    }

    public function store(GuardarCustodioSolicitud $solicitud): JsonResponse
    {
        $custodio = $this->servicio->crearCustodio($solicitud->validated());

        return (new CustodioRecurso($custodio->refresh()))->response()->setStatusCode(201);
    }

    public function update(GuardarCustodioSolicitud $solicitud, Custodio $custodio): CustodioRecurso
    {
        return new CustodioRecurso($this->servicio->actualizarCustodio($custodio, $solicitud->validated() + ['cargo' => null])->load('unidad'));
    }

    public function desactivar(Custodio $custodio): CustodioRecurso
    {
        Gate::authorize('update', $custodio);
        $this->servicio->desactivarCustodio($custodio);

        return new CustodioRecurso($custodio);
    }

    public function activar(Custodio $custodio): CustodioRecurso
    {
        Gate::authorize('update', $custodio);
        $this->servicio->activarCustodio($custodio);

        return new CustodioRecurso($custodio);
    }
}
