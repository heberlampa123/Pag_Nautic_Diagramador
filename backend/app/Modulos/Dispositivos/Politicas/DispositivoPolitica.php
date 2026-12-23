<?php

namespace App\Modulos\Dispositivos\Politicas;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Auth\Access\Response;

/**
 * Se ven según el ambiente donde están y se registran o editan con dispositivos.gestionar
 * en un ámbito que contenga su ubicación principal (RN-19).
 */
class DispositivoPolitica
{
    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    public function viewAny(Usuario $actor): bool
    {
        return $actor->tienePermiso('consultas.ver') || $actor->tienePermiso('consultas.institucion');
    }

    public function view(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return $dispositivo->ambiente_id === null
            ? self::veePorUbicar($actor)
            : $this->acceso->puedeVer($actor, Ambiente::NIVEL, $dispositivo->ambiente_id);
    }

    /** Los equipos por ubicar son de la institución: los ven quienes registran o ubican equipos. */
    public static function veePorUbicar(Usuario $actor): bool
    {
        return $actor->tienePermiso('dispositivos.gestionar') || $actor->tienePermiso('dispositivos.operar');
    }

    /** Ubicar un equipo por ubicar en un ambiente: quien registra u opera equipos en ese ambiente. */
    public function ubicar(Usuario $actor, Dispositivo $dispositivo, int $ambienteId): bool
    {
        return $actor->tienePermisoEn('dispositivos.gestionar', Ambiente::NIVEL, $ambienteId)
            || $actor->tienePermisoEn('dispositivos.operar', Ambiente::NIVEL, $ambienteId);
    }

    /** Devolverlo al almacén: quien puede ubicar equipos en el ambiente donde está. */
    public function quitar(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return $dispositivo->ambiente_id === null ? self::veePorUbicar($actor) : $this->ubicar($actor, $dispositivo, $dispositivo->ambiente_id);
    }

    /** Sin ambiente: ¿puede registrar en alguno? */
    public function create(Usuario $actor, ?int $ambienteId = null): bool
    {
        return $ambienteId
            ? $actor->tienePermisoEn('dispositivos.gestionar', Ambiente::NIVEL, $ambienteId)
            : $actor->tienePermiso('dispositivos.gestionar');
    }

    public function update(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return $this->create($actor, $dispositivo->ambiente_id);
    }

    /** Cambiar ubicación, estado o custodio y registrar mantenimientos, en el ámbito de su ubicación (RF-14 a RF-16). */
    public function operar(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return $dispositivo->ambiente_id === null
            ? $actor->tienePermiso('dispositivos.operar')
            : $actor->tienePermisoEn('dispositivos.operar', Ambiente::NIVEL, $dispositivo->ambiente_id);
    }

    /** Conectar, completar o desconectar sus cables, en el ámbito de su ubicación (RN-18). */
    public function conectar(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return ! $dispositivo->estaDadoDeBaja() && $dispositivo->ambiente_id !== null && $actor->tienePermisoEn('conexiones.gestionar', Ambiente::NIVEL, $dispositivo->ambiente_id);
    }

    /** Interfaces lógicas, VLAN de puertos y direcciones IP, en el ámbito de su ubicación (RF-23, RF-39, RF-40). */
    public function direccionar(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return ! $dispositivo->estaDadoDeBaja() && $dispositivo->ambiente_id !== null && $actor->tienePermisoEn('direccionamiento.gestionar', Ambiente::NIVEL, $dispositivo->ambiente_id);
    }

    /** La MAC de un puerto: quien edita el equipo o quien configura su red. */
    public function anotarMac(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return $this->update($actor, $dispositivo) || $this->direccionar($actor, $dispositivo);
    }

    /** Fotos y documentos del dispositivo: quien lo registra o quien lo opera (RF-49). */
    public function adjuntar(Usuario $actor, Dispositivo $dispositivo): bool
    {
        return $this->update($actor, $dispositivo) || $this->operar($actor, $dispositivo);
    }

    /** Llevarlo a otro ambiente exige permiso también en el destino (CU-07). */
    public function trasladar(Usuario $actor, Dispositivo $dispositivo, int $destinoId): Response
    {
        if (! $this->operar($actor, $dispositivo)) {
            return Response::deny();
        }

        return $actor->tienePermisoEn('dispositivos.operar', Ambiente::NIVEL, $destinoId)
            ? Response::allow()
            : Response::deny('No tiene permiso en el ambiente de destino: solicite un permiso excepcional.');
    }
}
