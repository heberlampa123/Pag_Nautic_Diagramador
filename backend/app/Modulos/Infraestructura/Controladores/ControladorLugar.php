<?php

namespace App\Modulos\Infraestructura\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Infraestructura\Recursos\LugarRecurso;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Acciones comunes a sedes, edificios, pisos y ambientes: ver, dar de baja y reactivar.
 */
abstract class ControladorLugar extends Controller
{
    public function __construct(
        protected ServicioInfraestructura $servicio,
        protected ServicioAccesoInfraestructura $acceso,
    ) {}

    /** Nombre del parámetro de ruta del lugar (sede, edificio, piso, ambiente). */
    abstract protected function parametro(): string;

    protected function lugar(Request $request): Model
    {
        return $request->route($this->parametro());
    }

    public function show(Request $request): LugarRecurso
    {
        $lugar = $this->lugar($request);
        Gate::authorize('view', $lugar);

        return (new LugarRecurso($this->conConteo($lugar)))->conRuta();
    }

    public function baja(Request $request): LugarRecurso
    {
        $lugar = $this->lugar($request);
        Gate::authorize('update', $lugar);
        $this->servicio->darDeBaja($lugar);

        return (new LugarRecurso($this->conConteo($lugar)))->conRuta();
    }

    public function reactivar(Request $request): LugarRecurso
    {
        $lugar = $this->lugar($request);
        Gate::authorize('update', $lugar);
        $this->servicio->reactivar($lugar);

        return (new LugarRecurso($this->conConteo($lugar)))->conRuta();
    }

    /** Lista de un nivel: visible para el usuario, sin bajas salvo ?bajas=1, con el conteo de lo que contiene. */
    protected function listar(Builder $consulta, Request $request, string $nivel): AnonymousResourceCollection
    {
        $lugares = $this->acceso->filtrarVisibles($consulta, $request->user(), $nivel)
            ->when(! $request->boolean('bajas'), fn ($q) => $q->activos())
            ->when(method_exists($consulta->getModel(), 'hijos'),
                fn ($q) => $q->withCount(['hijos as hijos_count' => fn ($h) => $h->activos()]))
            ->get();

        return LugarRecurso::collection($lugares);
    }

    protected function conConteo(Model $lugar): Model
    {
        return method_exists($lugar, 'hijos') ? $lugar->loadCount(['hijos as hijos_count' => fn ($h) => $h->activos()]) : $lugar;
    }
}
