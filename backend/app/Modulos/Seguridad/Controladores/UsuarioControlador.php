<?php

namespace App\Modulos\Seguridad\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Seguridad\Modelos\AsignacionRol;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Recursos\AsignacionRolRecurso;
use App\Modulos\Seguridad\Recursos\UsuarioRecurso;
use App\Modulos\Seguridad\Servicios\PasswordTemporal;
use App\Modulos\Seguridad\Servicios\ServicioUsuarios;
use App\Modulos\Seguridad\Solicitudes\AsignarRolSolicitud;
use App\Modulos\Seguridad\Solicitudes\GuardarUsuarioSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Administración de usuarios (RF-02, RF-03). No hay eliminación (RN-16).
 */
class UsuarioControlador extends Controller
{
    public function __construct(private ServicioUsuarios $servicio) {}

    /** Filtros: buscar (nombre, usuario o correo), estado (activos|inactivos), rol_id, por_pagina (máx. 100). */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Usuario::class);

        $usuarios = Usuario::query()
            ->with('asignacionesRol.rol')
            ->when($request->string('buscar')->trim()->value(), fn ($q, $texto) => $q->where(fn ($q) => $q
                ->whereLike('nombre', "%{$texto}%")
                ->orWhereLike('usuario', "%{$texto}%")
                ->orWhereLike('correo', "%{$texto}%")))
            ->when($request->query('estado') === 'activos', fn ($q) => $q->where('activo', true))
            ->when($request->query('estado') === 'inactivos', fn ($q) => $q->where('activo', false))
            ->when($request->integer('rol_id'), fn ($q, $id) => $q->whereHas('asignacionesRol', fn ($a) => $a->where('rol_id', $id)))
            ->orderBy('nombre')
            ->paginate(min(max($request->integer('por_pagina', 15), 1), 100))
            ->withQueryString();

        return UsuarioRecurso::collection($usuarios);
    }

    public function store(GuardarUsuarioSolicitud $solicitud): JsonResponse
    {
        Gate::authorize('create', Usuario::class);
        $usuario = $this->servicio->crear($solicitud->validated(), $temporal = PasswordTemporal::generar());

        return $this->conPassword($usuario, $temporal, 201);
    }

    public function show(Usuario $usuario): UsuarioRecurso
    {
        Gate::authorize('view', $usuario);

        return new UsuarioRecurso($usuario->load('asignacionesRol.rol'));
    }

    public function update(GuardarUsuarioSolicitud $solicitud, Usuario $usuario): UsuarioRecurso
    {
        Gate::authorize('update', $usuario);
        $this->servicio->actualizar($usuario, $solicitud->validated());

        return new UsuarioRecurso($usuario->load('asignacionesRol.rol'));
    }

    public function activar(Usuario $usuario): UsuarioRecurso
    {
        Gate::authorize('update', $usuario);
        $this->servicio->activar($usuario);

        return new UsuarioRecurso($usuario->load('asignacionesRol.rol'));
    }

    public function desactivar(Request $request, Usuario $usuario): UsuarioRecurso
    {
        Gate::authorize('update', $usuario);
        $this->servicio->desactivar($usuario, $request->user());

        return new UsuarioRecurso($usuario->load('asignacionesRol.rol'));
    }

    public function restablecerPassword(Request $request, Usuario $usuario): JsonResponse
    {
        Gate::authorize('update', $usuario);
        $this->servicio->restablecerPassword($usuario, $temporal = PasswordTemporal::generar(), $request->user());

        return $this->conPassword($usuario, $temporal);
    }

    public function asignarRol(AsignarRolSolicitud $solicitud, Usuario $usuario): JsonResponse
    {
        Gate::authorize('update', $usuario);
        $asignacion = $this->servicio->asignarRol($usuario, $solicitud->validated());

        return (new AsignacionRolRecurso($asignacion->load('rol')))->response()->setStatusCode(201);
    }

    public function quitarAsignacion(Usuario $usuario, AsignacionRol $asignacion): Response
    {
        Gate::authorize('update', $usuario);
        abort_unless($asignacion->usuario_id === $usuario->id, 404);
        $this->servicio->quitarAsignacion($asignacion);

        return response()->noContent();
    }

    /** Única vez que la contraseña temporal sale del servidor: se guarda cifrada y ningún navegador debe conservarla. */
    private function conPassword(Usuario $usuario, string $temporal, int $estado = 200): JsonResponse
    {
        return (new UsuarioRecurso($usuario->load('asignacionesRol.rol')))->additional(['password_temporal' => $temporal])
            ->response()->setStatusCode($estado)->header('Cache-Control', 'no-store, private');
    }
}
