<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modo de un puerto (RF-40, RN-29): en acceso lleva una sola VLAN; en troncal, al menos una VLAN
 * permitida y una nativa. Todas del mismo dominio. Sin modo, el puerto queda sin configurar.
 */
class ServicioVlanPuerto
{
    /** @param array{modo_puerto: string|null, vlan_acceso_id?: int|null, vlan_nativa_id?: int|null, vlans?: list<int>} $datos */
    public function configurar(Interfaz $puerto, array $datos): void
    {
        if (! $puerto->admiteVlan()) {
            $this->rechazar('modo_puerto', "{$puerto->nombre} no lleva VLAN: solo puertos de cobre o fibra y agregaciones.");
        }
        if ($puerto->agregacion_id) {
            $this->rechazar('modo_puerto', "{$puerto->nombre} es parte de {$puerto->agregacion->nombre}: configure la VLAN en la agregación.");
        }

        $modo = $datos['modo_puerto'] ?? null;
        $acceso = null;
        $nativa = null;
        $permitidas = collect();
        if ($modo === 'acceso') {
            $acceso = Vlan::find($datos['vlan_acceso_id'] ?? 0) ?? $this->rechazar('vlan_acceso_id', 'Un puerto de acceso lleva una VLAN.');
        }
        if ($modo === 'troncal') {
            $permitidas = Vlan::whereIn('id', $datos['vlans'] ?? [])->get();
            if ($permitidas->isEmpty()) {
                $this->rechazar('vlans', 'Un puerto troncal transporta al menos una VLAN.');
            }
            $nativa = Vlan::find($datos['vlan_nativa_id'] ?? 0) ?? $this->rechazar('vlan_nativa_id', 'Elija la VLAN nativa del troncal.');
            if ($permitidas->push($nativa)->pluck('dominio_direccionamiento_id')->unique()->count() > 1) {
                $this->rechazar('vlans', 'Las VLAN del troncal deben ser del mismo dominio.');
            }
            $permitidas->pop();
        }

        DB::transaction(function () use ($puerto, $modo, $acceso, $nativa, $permitidas) {
            $puerto->forceFill(['modo_puerto' => $modo, 'vlan_acceso_id' => $acceso?->id, 'vlan_nativa_id' => $nativa?->id])->save();
            $puerto->vlansPermitidas()->sync($permitidas->pluck('id')->all());
        });
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
