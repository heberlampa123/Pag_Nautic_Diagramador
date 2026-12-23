<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * VLAN de un dominio (RF-22, RN-48). Una VLAN en uso no cambia de dominio ni se elimina.
 */
class ServicioVlans
{
    /** @param array{dominio_direccionamiento_id?: int, numero: int, nombre: string, color?: string} $datos */
    public function guardar(array $datos, ?Vlan $vlan = null): Vlan
    {
        $vlan ??= new Vlan(['dominio_direccionamiento_id' => $datos['dominio_direccionamiento_id']]);
        $vlan->fill(Arr::only($datos, ['numero', 'nombre', 'color']))->save();

        return $this->conConteos($vlan);
    }

    public function eliminar(Vlan $vlan): void
    {
        if ($vlan->enUso()) {
            throw ValidationException::withMessages(['vlan' => "La VLAN {$vlan->numero} está en uso (puertos, routers, Wi-Fi o subredes) y no puede eliminarse."]);
        }
        $vlan->delete();
    }

    public function conConteos(Vlan $vlan): Vlan
    {
        return $vlan->load('dominio')->loadCount(['subredes', 'puertosAcceso', 'puertosTroncales', 'puertosNativa', 'redesRouter', 'redesWifi']);
    }
}
