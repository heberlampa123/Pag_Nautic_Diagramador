<?php

namespace App\Modulos\Consultas\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Organizacion\Modelos\Custodio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Búsqueda global (RF-26): dispositivos y ambientes que el usuario puede ver, agrupados. */
class BusquedaControlador extends Controller
{
    private const LIMITE = 8;

    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    /** ?q (mínimo 2 caracteres) */
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Dispositivo::class);
        $texto = $request->string('q')->trim()->value();
        if (mb_strlen($texto) < 2) {
            return response()->json(['data' => ['dispositivos' => [], 'ambientes' => []]]);
        }
        $usuario = $request->user();
        $visibles = $this->acceso->filtrarVisibles(Ambiente::query(), $usuario, Ambiente::NIVEL)->select('ambientes.id');

        $dispositivos = ConsultaInventario::buscar(Dispositivo::query(), $texto, $usuario->can('viewAny', Custodio::class))
            ->whereIn('ambiente_id', $visibles)
            ->with('modelo.tipo', 'ambiente.piso.edificio.sede')
            ->orderByRaw('lower(nombre) = lower(?) desc', [$texto])
            ->orderBy('nombre')
            ->limit(self::LIMITE)
            ->get();

        $ambientes = Ambiente::query()
            ->whereIn('id', $visibles)
            ->whereNull('dado_de_baja_en')
            ->where(fn ($q) => $q->whereLike('nombre', "%{$texto}%")->orWhereLike('codigo', "%{$texto}%"))
            ->with('piso.edificio.sede')
            ->addSelect(['dispositivos_count' => Dispositivo::selectRaw('count(*)')
                ->whereColumn('ambiente_id', 'ambientes.id')
                ->where('estado', '!=', Dispositivo::DADO_DE_BAJA)])
            ->orderBy('nombre')
            ->limit(self::LIMITE)
            ->get();

        return response()->json(['data' => [
            'dispositivos' => $dispositivos->map(fn (Dispositivo $d) => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'codigo_interno' => $d->codigo_interno,
                'codigo_patrimonial' => $d->codigo_patrimonial,
                'icono' => $d->modelo->tipo->icono,
                'estado' => $d->estado,
                'ubicacion' => $this->ruta($d->ambiente),
            ]),
            'ambientes' => $ambientes->map(fn (Ambiente $a) => [
                'id' => $a->id,
                'nombre' => $a->nombre,
                'piso_id' => $a->piso_id,
                'ubicacion' => $this->ruta($a),
                'dispositivos' => $a->dispositivos_count,
            ]),
        ]]);
    }

    /** "Central / Edificio B / Piso 2 / Laboratorio 3" */
    private function ruta(Ambiente $a): string
    {
        return implode(' / ', [$a->piso->edificio->sede->nombre, $a->piso->edificio->nombre, $a->piso->nombre, $a->nombre]);
    }
}
