<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\EnlaceLogico;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Enlaces del modo lógico: cable → interfaz de un equipo → interfaz de otro. Se guardan aparte del
 * cableado físico; si las dos interfaces ya están unidas por un cable, el enlace apunta a esa conexión.
 */
class ServicioEnlacesLogicos
{
    /**
     * Interfaces del equipo con si sirven para el cable elegido y, si no, por qué.
     *
     * @return list<array<string, mixed>>
     */
    public function puertos(Dispositivo $dispositivo, ?TipoCable $cable): array
    {
        $interfaces = $dispositivo->interfaces()->orderBy('clase')->orderBy('id')->get();
        $enlaces = $this->enlacesDe($interfaces->pluck('id'));
        $funciones = ServicioRedIp::funcionesPuertos($dispositivo);

        return $interfaces->map(function (Interfaz $i) use ($cable, $enlaces, $funciones) {
            $enlace = $enlaces->first(fn (EnlaceLogico $e) => in_array($i->id, [$e->interfaz_a_id, $e->interfaz_b_id], true));
            $otro = $enlace ? ($enlace->interfaz_a_id === $i->id ? $enlace->interfazB : $enlace->interfazA) : null;
            $motivo = $otro ? "Enlazado con {$otro->dispositivo->nombre} {$otro->nombre}" : $this->motivo($i, $cable);

            return [
                'id' => $i->id,
                'nombre' => $i->nombre,
                'clase' => $i->clase,
                'medio' => $i->medio,
                'funcion' => $funciones[$i->id] ?? null,
                'disponible' => $motivo === null,
                'motivo' => $motivo,
                'enlace_id' => $enlace?->id,
            ];
        })->values()->all();
    }

    public function crear(array $datos, Usuario $autor): EnlaceLogico
    {
        return DB::transaction(function () use ($datos, $autor) {
            $cable = TipoCable::findOrFail($datos['tipo_cable_id']);
            /** @var Collection<int, Interfaz> $interfaces */
            $interfaces = Interfaz::whereIn('id', [$datos['a'], $datos['b']])->lockForUpdate()->with('dispositivo')->get()->keyBy('id');
            $a = $interfaces[$datos['a']];
            $b = $interfaces[$datos['b']];
            if ($a->dispositivo_id === $b->dispositivo_id) {
                throw ValidationException::withMessages(['b' => 'Los dos extremos son del mismo equipo.']);
            }
            foreach (['a' => $a, 'b' => $b] as $campo => $i) {
                Gate::forUser($autor)->authorize('direccionar', $i->dispositivo);
                $motivo = $this->enlacesDe(collect([$i->id]))->isNotEmpty() ? "{$i->nombre} ya tiene un enlace lógico." : $this->motivo($i, $cable);
                if ($motivo) {
                    throw ValidationException::withMessages([$campo => "{$i->dispositivo->nombre} {$i->nombre}: {$motivo}"]);
                }
            }

            return EnlaceLogico::create([
                'interfaz_a_id' => $a->id,
                'interfaz_b_id' => $b->id,
                'tipo_cable_id' => $cable->id,
                'conexion_id' => $this->conexionEntre($a, $b),
                'descripcion' => $datos['descripcion'] ?? null,
            ]);
        });
    }

    public function actualizar(EnlaceLogico $enlace, array $datos): EnlaceLogico
    {
        $cable = TipoCable::findOrFail($datos['tipo_cable_id']);
        foreach (['a' => $enlace->interfazA, 'b' => $enlace->interfazB] as $campo => $i) {
            if ($motivo = $this->motivo($i, $cable)) {
                throw ValidationException::withMessages(['tipo_cable_id' => "{$i->nombre}: {$motivo}"]);
            }
        }
        $enlace->update(['tipo_cable_id' => $cable->id, 'descripcion' => $datos['descripcion'] ?? null]);

        return $enlace;
    }

    /** @param  Collection<int, int>  $interfaces */
    public function enlacesDe(Collection $interfaces): Collection
    {
        return EnlaceLogico::where(fn ($q) => $q->whereIn('interfaz_a_id', $interfaces)->orWhereIn('interfaz_b_id', $interfaces))
            ->with('interfazA.dispositivo', 'interfazB.dispositivo', 'tipoCable')->orderBy('id')->get();
    }

    /** Por qué la interfaz no sirve con ese cable (sin contar si ya tiene enlace). */
    private function motivo(Interfaz $i, ?TipoCable $cable): ?string
    {
        return match (true) {
            ! $i->habilitada => 'Inhabilitada',
            $i->tipo_logico === 'loopback' => 'Loopback: no se enlaza',
            $i->agregacion_id !== null => 'Miembro de una agregación: enlace la agregación',
            // Las interfaces lógicas (VLAN, subinterfaz, agregación) aceptan cualquier medio.
            $cable !== null && $i->medio !== 'virtual' && $i->medio !== $cable->medio => "Puerto de {$i->medio}",
            default => null,
        };
    }

    /** La conexión física vigente que une directamente las dos interfaces, si existe. */
    private function conexionEntre(Interfaz $a, Interfaz $b): ?int
    {
        return ExtremoConexion::where('interfaz_id', $a->id)->where('activo', true)
            ->whereIn('conexion_id', ExtremoConexion::where('interfaz_id', $b->id)->where('activo', true)->select('conexion_id'))
            ->value('conexion_id');
    }
}
