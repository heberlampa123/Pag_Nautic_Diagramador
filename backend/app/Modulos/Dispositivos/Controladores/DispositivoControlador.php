<?php

namespace App\Modulos\Dispositivos\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Consultas\Servicios\ServicioExportacion;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Recursos\DispositivoRecurso;
use App\Modulos\Dispositivos\Recursos\EventoRecurso;
use App\Modulos\Dispositivos\Recursos\InterfazRecurso;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Dispositivos\Servicios\ListadoInventario;
use App\Modulos\Dispositivos\Servicios\ServicioCicloVida;
use App\Modulos\Dispositivos\Servicios\ServicioDispositivos;
use App\Modulos\Dispositivos\Solicitudes\CambiarCustodioSolicitud;
use App\Modulos\Dispositivos\Solicitudes\CambiarEstadoSolicitud;
use App\Modulos\Dispositivos\Solicitudes\CambiarUbicacionSolicitud;
use App\Modulos\Dispositivos\Solicitudes\EditarDispositivoSolicitud;
use App\Modulos\Dispositivos\Solicitudes\EditarInterfazSolicitud;
use App\Modulos\Dispositivos\Solicitudes\MontarDispositivoSolicitud;
use App\Modulos\Dispositivos\Solicitudes\RegistrarDispositivoSolicitud;
use App\Modulos\Dispositivos\Solicitudes\ReglasMontaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DispositivoControlador extends Controller
{
    private const RELACIONES = ['modelo.tipo', 'fabricante', 'ambiente.piso.edificio.sede', 'custodio', 'rack'];

    public function __construct(
        private ServicioDispositivos $servicio,
        private ServicioCicloVida $cicloVida,
        private ConsultaInventario $inventario,
    ) {}

    /** Filtros en ConsultaInventario::filtrar (RF-26); ?por_pagina (máx. 100) */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Dispositivo::class);

        return DispositivoRecurso::collection($this->inventario->filtrar($request)
            ->with(self::RELACIONES)
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(min(max($request->integer('por_pagina', 15), 1), 100))
            ->withQueryString());
    }

    /** La lista con sus filtros, en ?formato=xlsx|csv|pdf (RF-30). */
    public function exportar(Request $request, ListadoInventario $listado, ServicioExportacion $exportacion): StreamedResponse
    {
        Gate::authorize('viewAny', Dispositivo::class);

        return $exportacion->descargar($request, 'Dispositivos', $this->inventario->textoFiltros($request), [
            $listado->hoja($this->inventario->filtrar($request), $request->user()),
        ]);
    }

    public function show(Dispositivo $dispositivo): DispositivoRecurso
    {
        Gate::authorize('view', $dispositivo);

        return $this->ficha($dispositivo);
    }

    public function store(RegistrarDispositivoSolicitud $solicitud): JsonResponse
    {
        $dispositivo = $this->servicio->registrar($solicitud->validated(), $solicitud->user());

        return $this->ficha($dispositivo)->response()->setStatusCode(201);
    }

    public function update(EditarDispositivoSolicitud $solicitud, Dispositivo $dispositivo): DispositivoRecurso
    {
        return $this->ficha($this->servicio->actualizar($dispositivo, $solicitud->validated()));
    }

    public function montar(MontarDispositivoSolicitud $solicitud, Dispositivo $dispositivo): DispositivoRecurso
    {
        return $this->ficha($this->servicio->montar($dispositivo, $solicitud->validated(), $solicitud->user()));
    }

    public function cambiarUbicacion(CambiarUbicacionSolicitud $solicitud, Dispositivo $dispositivo): DispositivoRecurso
    {
        return $this->ficha($this->cicloVida->cambiarUbicacion($dispositivo, $solicitud->validated(), $solicitud->user()));
    }

    public function ubicar(Request $request, Dispositivo $dispositivo): DispositivoRecurso
    {
        $datos = $request->validate([
            'ambiente_id' => ['required', 'integer', Rule::exists('ambientes', 'id')->whereNull('dado_de_baja_en')],
            'plano_x' => ['nullable', 'integer', 'between:-100000,100000'],
            'plano_y' => ['nullable', 'integer', 'between:-100000,100000'],
            // Soltado en la vista del rack: además se monta en él.
            ...ReglasMontaje::reglas(),
        ], ['ambiente_id.required' => 'Suéltelo sobre un ambiente.', 'ambiente_id.exists' => 'El ambiente no existe o está dado de baja.', ...ReglasMontaje::mensajes()]);
        Gate::authorize('ubicar', [$dispositivo, (int) $datos['ambiente_id']]);

        return $this->ficha($this->cicloVida->ubicar($dispositivo, $datos, $request->user()));
    }

    /** Quitar un equipo del diagrama: vuelve al almacén, «por ubicar». */
    public function devolverAlmacen(Request $request, Dispositivo $dispositivo): DispositivoRecurso
    {
        Gate::authorize('quitar', $dispositivo);
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);

        return $this->ficha($this->cicloVida->devolverAlmacen($dispositivo, $datos['motivo'] ?? null, $request->user()));
    }

    public function cambiarEstado(CambiarEstadoSolicitud $solicitud, Dispositivo $dispositivo): DispositivoRecurso
    {
        return $this->ficha($this->cicloVida->cambiarEstado($dispositivo, $solicitud->validated(), $solicitud->user()));
    }

    public function cambiarCustodio(CambiarCustodioSolicitud $solicitud, Dispositivo $dispositivo): DispositivoRecurso
    {
        return $this->ficha($this->cicloVida->cambiarCustodio($dispositivo, $solicitud->validated(), $solicitud->user()));
    }

    /** Línea de tiempo, del más reciente al más antiguo (RF-14 a RF-16). */
    public function eventos(Dispositivo $dispositivo): AnonymousResourceCollection
    {
        Gate::authorize('view', $dispositivo);

        return EventoRecurso::collection($dispositivo->eventos()
            ->with('autor', 'ambienteOrigen.piso.edificio', 'ambienteDestino.piso.edificio', 'custodioAnterior', 'custodioNuevo')
            ->orderByDesc('ocurrido_en')
            ->orderByDesc('id')
            ->get());
    }

    public function actualizarInterfaz(EditarInterfazSolicitud $solicitud, Dispositivo $dispositivo, int $interfaz): InterfazRecurso
    {
        return new InterfazRecurso($this->servicio->actualizarInterfaz(
            $dispositivo,
            $dispositivo->interfaces()->where('clase', 'fisica')->findOrFail($interfaz),
            $solicitud->validated(),
        ));
    }

    private function ficha(Dispositivo $dispositivo): DispositivoRecurso
    {
        $dispositivo->load([
            ...self::RELACIONES, 'modelo.tipo.atributos',
            'interfaces' => fn ($q) => $q->where('clase', 'fisica'),
        ]);
        if ($dispositivo->modelo->tipo->es_rack) {
            $dispositivo->load('montados.modelo.tipo');
        }

        return new DispositivoRecurso($dispositivo);
    }
}
