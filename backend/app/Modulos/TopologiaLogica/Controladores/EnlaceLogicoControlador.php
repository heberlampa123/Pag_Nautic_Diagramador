<?php

namespace App\Modulos\TopologiaLogica\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\EnlaceLogico;
use App\Modulos\TopologiaLogica\Servicios\ServicioEnlacesLogicos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Enlaces del modo lógico: alta por cable → puerto → puerto, consulta, cambio de cable y baja. */
class EnlaceLogicoControlador extends Controller
{
    public function __construct(private ServicioEnlacesLogicos $servicio) {}

    public function puertos(Request $request, Dispositivo $dispositivo): JsonResponse
    {
        Gate::authorize('view', $dispositivo);
        $datos = $request->validate(['tipo_cable_id' => ['nullable', 'integer', 'exists:tipos_cable,id']]);
        $cable = isset($datos['tipo_cable_id']) ? TipoCable::find($datos['tipo_cable_id']) : null;

        return response()->json(['data' => $this->servicio->puertos($dispositivo, $cable)]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'tipo_cable_id' => ['required', 'integer', 'exists:tipos_cable,id'],
            'a' => ['required', 'integer', 'exists:interfaces,id'],
            'b' => ['required', 'integer', 'exists:interfaces,id', 'different:a'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->datos($this->servicio->crear($datos, $request->user()))], 201);
    }

    public function show(EnlaceLogico $enlace): JsonResponse
    {
        Gate::authorize('view', $enlace->interfazA->dispositivo);

        return response()->json(['data' => $this->datos($enlace)]);
    }

    public function update(Request $request, EnlaceLogico $enlace): JsonResponse
    {
        $this->autorizar($enlace);
        $datos = $request->validate([
            'tipo_cable_id' => ['required', 'integer', 'exists:tipos_cable,id'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->datos($this->servicio->actualizar($enlace, $datos))]);
    }

    public function destroy(EnlaceLogico $enlace): Response
    {
        $this->autorizar($enlace);
        $enlace->delete();

        return response()->noContent();
    }

    /** Cambiarlo o quitarlo exige gestionar el direccionamiento de los dos equipos. */
    private function autorizar(EnlaceLogico $enlace): void
    {
        Gate::authorize('direccionar', $enlace->interfazA->dispositivo);
        Gate::authorize('direccionar', $enlace->interfazB->dispositivo);
    }

    private function datos(EnlaceLogico $e): array
    {
        $e->loadMissing('interfazA.dispositivo', 'interfazB.dispositivo', 'tipoCable');
        $extremo = fn (Interfaz $i) => ['dispositivo_id' => $i->dispositivo_id, 'dispositivo' => $i->dispositivo->nombre, 'interfaz_id' => $i->id, 'puerto' => $i->nombre];

        return [
            'id' => $e->id,
            'a' => $extremo($e->interfazA),
            'b' => $extremo($e->interfazB),
            'tipo_cable' => ['id' => $e->tipoCable->id, 'nombre' => $e->tipoCable->nombre, 'medio' => $e->tipoCable->medio],
            'conexion_id' => $e->conexion_id,
            'descripcion' => $e->descripcion,
            'creado' => $e->created_at?->toIso8601String(),
        ];
    }
}
