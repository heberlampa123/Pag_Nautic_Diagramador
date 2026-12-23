<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Interfaces lógicas de un dispositivo (RF-23): de VLAN, subinterfaces, agregaciones y loopback,
 * y la interfaz de gestión (una por dispositivo).
 */
class ServicioInterfacesLogicas
{
    private const PREFIJOS = ['vlan' => 'Vlan', 'agregacion' => 'Port-channel', 'loopback' => 'Loopback'];

    /**
     * @param  array{tipo_logico?: string, nombre?: string|null, vlan_id?: int|null, padre_id?: int|null,
     *     miembros?: list<int>, habilitada?: bool, es_gestion?: bool}  $datos
     */
    public function guardar(Dispositivo $dispositivo, array $datos, ?Interfaz $interfaz = null): Interfaz
    {
        $tipo = $interfaz?->tipo_logico ?? $datos['tipo_logico'];
        $vlan = isset($datos['vlan_id']) ? Vlan::find($datos['vlan_id']) : null;
        $padre = null;

        if (in_array($tipo, ['vlan', 'subinterfaz'], true) && ! $vlan) {
            $this->rechazar('vlan_id', 'Elija la VLAN de la interfaz.');
        }
        if ($tipo === 'vlan') {
            $repetida = $dispositivo->interfaces()->where('tipo_logico', 'vlan')->where('vlan_id', $vlan->id)
                ->when($interfaz, fn ($q) => $q->whereKeyNot($interfaz->id))->value('nombre');
            if ($repetida) {
                $this->rechazar('vlan_id', "El equipo ya tiene la interfaz {$repetida} para la VLAN {$vlan->numero}.");
            }
        }
        if ($tipo === 'subinterfaz') {
            $padre = $dispositivo->interfaces()->find($interfaz?->padre_id ?? $datos['padre_id'] ?? 0);
            if (! $padre || ! $padre->admiteVlan()) {
                $this->rechazar('padre_id', 'Elija el puerto del equipo sobre el que va la subinterfaz.');
            }
        }
        $miembros = collect();
        if ($tipo === 'agregacion') {
            $miembros = $dispositivo->interfaces()->whereIn('id', $datos['miembros'] ?? [])->get();
            if ($miembros->count() < 2 || $miembros->count() !== count(array_unique($datos['miembros'] ?? []))) {
                $this->rechazar('miembros', 'Elija al menos dos puertos del equipo para la agregación.');
            }
            $ocupado = $miembros->first(fn (Interfaz $m) => $m->clase !== 'fisica' || ! $m->admiteVlan()
                || ($m->agregacion_id && $m->agregacion_id !== $interfaz?->id));
            if ($ocupado) {
                $this->rechazar('miembros', "El puerto {$ocupado->nombre} no puede sumarse: ya está en otra agregación o no lleva VLAN.");
            }
        }

        $nombre = trim((string) ($datos['nombre'] ?? '')) ?: $interfaz?->nombre ?? $this->nombrePorDefecto($dispositivo, $tipo, $vlan, $padre);
        if ($dispositivo->interfaces()->where('nombre', $nombre)->when($interfaz, fn ($q) => $q->whereKeyNot($interfaz->id))->exists()) {
            $this->rechazar('nombre', "El equipo ya tiene una interfaz llamada {$nombre}.");
        }

        return DB::transaction(function () use ($dispositivo, $datos, $interfaz, $tipo, $vlan, $padre, $miembros, $nombre) {
            $interfaz ??= (new Interfaz)->forceFill([
                'dispositivo_id' => $dispositivo->id, 'clase' => 'logica', 'medio' => 'virtual', 'tipo_logico' => $tipo,
                'padre_id' => $padre?->id,
            ]);
            $interfaz->forceFill([
                'nombre' => $nombre,
                'vlan_id' => in_array($tipo, ['vlan', 'subinterfaz'], true) ? $vlan->id : null,
                'habilitada' => $datos['habilitada'] ?? $interfaz->habilitada ?? true,
            ])->save();

            if ($tipo === 'agregacion') {
                // Los puertos que salen pierden la agregación; los que entran dejan su VLAN propia: la lleva el Port-channel.
                Interfaz::where('agregacion_id', $interfaz->id)->whereNotIn('id', $miembros->modelKeys())->update(['agregacion_id' => null]);
                foreach ($miembros as $m) {
                    $m->vlansPermitidas()->detach();
                    $m->forceFill(['agregacion_id' => $interfaz->id, 'modo_puerto' => null, 'vlan_acceso_id' => null, 'vlan_nativa_id' => null])->save();
                }
            }
            if (array_key_exists('es_gestion', $datos)) {
                $this->marcarGestion($dispositivo, $interfaz, (bool) $datos['es_gestion']);
            }

            return $interfaz->refresh();
        });
    }

    /** Una sola interfaz de gestión por equipo: marcar una desmarca la anterior. */
    public function marcarGestion(Dispositivo $dispositivo, Interfaz $interfaz, bool $es): void
    {
        if ($es) {
            $dispositivo->interfaces()->whereKeyNot($interfaz->id)->where('es_gestion', true)->update(['es_gestion' => false]);
        }
        $interfaz->forceFill(['es_gestion' => $es])->save();
    }

    /** Sus subinterfaces y direcciones IP se van con ella; los puertos de una agregación quedan sueltos. */
    public function eliminar(Interfaz $interfaz): void
    {
        DB::transaction(function () use ($interfaz) {
            Interfaz::where('agregacion_id', $interfaz->id)->update(['agregacion_id' => null]);
            $interfaz->delete();
        });
    }

    private function nombrePorDefecto(Dispositivo $dispositivo, string $tipo, ?Vlan $vlan, ?Interfaz $padre): string
    {
        if ($tipo === 'vlan') {
            return "Vlan{$vlan->numero}";
        }
        if ($tipo === 'subinterfaz') {
            return "{$padre->nombre}.{$vlan->numero}";
        }
        $prefijo = self::PREFIJOS[$tipo];
        $n = $tipo === 'loopback' ? 0 : 1;
        while ($dispositivo->interfaces()->where('nombre', $prefijo.$n)->exists()) {
            $n++;
        }

        return $prefijo.$n;
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
