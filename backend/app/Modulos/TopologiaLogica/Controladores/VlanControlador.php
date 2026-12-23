<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use App\Modulos\TopologiaLogica\Recursos\VlanRecurso;
use App\Modulos\TopologiaLogica\Servicios\ServicioVlans;
use App\Modulos\TopologiaLogica\Solicitudes\GuardarVlanSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * VLAN por dominio de direccionamiento (RF-22, RN-48).
 */
class VlanControlador extends Controller
{
    public function __construct(private ServicioVlans $servicio) {}

    /** Hasta 4094 por dominio: sin paginación, por dominio y número. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Vlan::class);
        $request->validate(['dominio_id' => ['nullable', 'integer']]);

        return VlanRecurso::collection(
            Vlan::with('dominio')->withCount(['subredes', 'puertosAcceso', 'puertosTroncales', 'puertosNativa', 'redesRouter', 'redesWifi'])
                ->when($request->integer('dominio_id'), fn ($q, $id) => $q->where('dominio_direccionamiento_id', $id))
                ->orderBy('dominio_direccionamiento_id')->orderBy('numero')->get(),
        );
    }

    public function store(GuardarVlanSolicitud $solicitud): JsonResponse
    {
        return (new VlanRecurso($this->servicio->guardar($solicitud->validated())))->response()->setStatusCode(201);
    }

    public function update(GuardarVlanSolicitud $solicitud, Vlan $vlan): VlanRecurso
    {
        return new VlanRecurso($this->servicio->guardar($solicitud->validated(), $vlan));
    }

    public function destroy(Vlan $vlan): Response
    {
        Gate::authorize('delete', $vlan);
        $this->servicio->eliminar($vlan);

        return response()->noContent();
    }
}
