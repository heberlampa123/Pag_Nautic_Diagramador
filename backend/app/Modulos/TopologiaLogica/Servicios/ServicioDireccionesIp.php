<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Direcciones IPv4 de las interfaces (RF-39): estática o reservada con una dirección de su subred
 * (RN-08) y única en el dominio (RN-30); dinámica sin dirección, la entrega el DHCP.
 */
class ServicioDireccionesIp
{
    /** @param array{subred_id: int, modo: string, direccion?: string|null} $datos */
    public function guardar(Interfaz $interfaz, array $datos, ?AsignacionIp $asignacion = null): AsignacionIp
    {
        $subred = Subred::findOrFail($datos['subred_id']);
        $direccion = $datos['modo'] === 'dinamica' ? null : trim((string) ($datos['direccion'] ?? ''));

        if ($direccion !== null) {
            $ip = Ipv4::aEntero($direccion);
            if ($ip === null) {
                $this->rechazar('direccion', 'Ingrese una dirección IPv4, ej. 192.168.10.20.');
            }
            if (! Ipv4::esAsignable(Ipv4::cidr($subred->red), $ip)) {
                $this->rechazar('direccion', "La IP {$direccion} no es una dirección asignable de {$subred->red}.");
            }
            $this->sinDuplicado($subred, $direccion, $asignacion);
        }

        $asignacion ??= new AsignacionIp(['interfaz_id' => $interfaz->id]);
        $asignacion->fill(['subred_id' => $subred->id, 'modo' => $datos['modo'], 'direccion' => $direccion]);
        try {
            $asignacion->save();
        } catch (QueryException $e) {
            // Otra persona la tomó entre la consulta y el guardado: el índice único responde.
            if ($e->getCode() === '23505') {
                $this->sinDuplicado($subred, $direccion, $asignacion);
            }
            throw $e;
        }

        return $asignacion;
    }

    private function sinDuplicado(Subred $subred, string $direccion, ?AsignacionIp $asignacion): void
    {
        $otra = AsignacionIp::where('dominio_direccionamiento_id', $subred->dominio_direccionamiento_id)->where('direccion', $direccion)
            ->when($asignacion?->exists, fn ($q) => $q->whereKeyNot($asignacion->id))
            ->with('interfaz.dispositivo')->first();
        if ($otra) {
            $this->rechazar('direccion', "La IP {$direccion} ya está asignada a {$otra->interfaz->dispositivo->nombre} ({$otra->interfaz->nombre}).");
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
