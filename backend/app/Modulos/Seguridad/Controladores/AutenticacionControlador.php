<?php

namespace App\Modulos\Seguridad\Controladores;

use App\Http\Controllers\Controller;
use App\Modulos\Seguridad\Recursos\UsuarioActualRecurso;
use App\Modulos\Seguridad\Servicios\ServicioAutenticacion;
use App\Modulos\Seguridad\Solicitudes\CambiarPasswordSolicitud;
use App\Modulos\Seguridad\Solicitudes\IniciarSesionSolicitud;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AutenticacionControlador extends Controller
{
    public function __construct(private ServicioAutenticacion $servicio) {}

    public function iniciarSesion(IniciarSesionSolicitud $solicitud): UsuarioActualRecurso
    {
        $usuario = $this->servicio->iniciarSesion($solicitud->string('usuario'), $solicitud->string('password'));

        return new UsuarioActualRecurso($usuario);
    }

    public function cerrarSesion(): Response
    {
        $this->servicio->cerrarSesion();

        return response()->noContent();
    }

    public function usuarioActual(Request $request): UsuarioActualRecurso
    {
        return new UsuarioActualRecurso($request->user());
    }

    public function cambiarPassword(CambiarPasswordSolicitud $solicitud): UsuarioActualRecurso
    {
        $usuario = $solicitud->user();
        $this->servicio->cambiarPassword($usuario, $solicitud->string('password'));

        return new UsuarioActualRecurso($usuario);
    }
}
