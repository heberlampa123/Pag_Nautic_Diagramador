<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Diagrama;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Diagrama lógico de un ambiente (RF-25): sus equipos activos, los
 * agregados y los de otros ambientes con los que tiene enlaces lógicos, unidos directamente equipo a equipo.
 * Cada equipo lleva su IP manual.
 */
class ServicioDiagramaLogico
{
    public function __construct(
        private ServicioAccesoInfraestructura $acceso,
        private ServicioEnlacesLogicos $enlacesLogicos,
        private ServicioWifi $wifi,
        private ServicioRedIp $red,
    ) {}

    /** IP de cada equipo según la red. @var array<int, array<string, mixed>> */
    private array $ips = [];

    public function diagrama(Ambiente $ambiente, Usuario $usuario): array
    {
        $guardado = Diagrama::where('ambiente_id', $ambiente->id)->where('tipo', 'logico')->first();
        $posiciones = $guardado?->disposicion['posiciones'] ?? [];
        // Equipos de otros ambientes o pisos traídos al diagrama para enlazarlos.
        $agregados = array_map('intval', $guardado?->disposicion['agregados'] ?? []);

        $propios = Dispositivo::vigentes()->where('ambiente_id', $ambiente->id)->with('modelo.tipo')->orderBy('nombre')->get()
            ->filter(fn (Dispositivo $d) => ! $d->modelo->tipo->es_pasivo && ! $d->modelo->tipo->es_rack)->keyBy('id');

        // Enlaces del modo lógico (independientes del cableado) de los equipos del ambiente y de los agregados.
        $enlacesLogicos = $this->enlacesLogicos->enlacesDe(
            Interfaz::whereIn('dispositivo_id', $propios->keys()->merge($agregados))->pluck('id'),
        )->filter(fn ($e) => ! $e->interfazA->dispositivo->estaDadoDeBaja() && ! $e->interfazB->dispositivo->estaDadoDeBaja());

        $externos = new EloquentCollection;
        foreach ($enlacesLogicos as $e) {
            foreach ([$e->interfazA->dispositivo, $e->interfazB->dispositivo] as $d) {
                if (! $propios->has($d->id)) {
                    $externos[$d->id] = $d;
                }
            }
        }
        // Wi-Fi: el router o AP de los clientes del ambiente y los clientes de sus AP, aunque estén en otro ambiente.
        $inalambricos = $this->wifi->asociacionesDe($propios->keys()->merge($agregados));
        foreach ($inalambricos as $a) {
            foreach ([$a->cliente, $a->red->emisor] as $d) {
                if (! $propios->has($d->id)) {
                    $externos[$d->id] = $d;
                }
            }
        }
        foreach (Dispositivo::vigentes()->whereNotNull('ambiente_id')->whereIn('id', $agregados)->get() as $d) {
            if (! $propios->has($d->id)) {
                $externos[$d->id] = $d;
            }
        }
        $externos->load('modelo.tipo', 'ambiente.piso.edificio');

        $this->ips = $this->red->calcular();
        $nodos = [];
        foreach ($propios as $d) {
            $nodos[] = $this->nodo($d, false, true, $posiciones);
        }
        foreach ($externos as $d) {
            $nodos[] = $this->nodo($d, true, $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $d->ambiente_id), $posiciones);
        }

        return [
            'ambiente' => ['id' => $ambiente->id, 'nombre' => $ambiente->nombre, 'piso_id' => $ambiente->piso_id, 'edificio_id' => $ambiente->piso->edificio_id],
            'version' => $guardado?->version_bloqueo ?? 0,
            'nodos' => array_map(fn (array $n) => $n + ['agregado' => in_array($n['id'], $agregados, true)], $nodos),
            'enlaces_logicos' => $enlacesLogicos->map(fn ($e) => [
                'id' => $e->id,
                'a' => $e->interfazA->dispositivo_id,
                'b' => $e->interfazB->dispositivo_id,
                'puerto_a' => $e->interfazA->nombre,
                'puerto_b' => $e->interfazB->nombre,
                'tipo_cable' => ['id' => $e->tipoCable->id, 'nombre' => $e->tipoCable->nombre, 'medio' => $e->tipoCable->medio],
                'conexion_id' => $e->conexion_id,
                'descripcion' => $e->descripcion,
            ])->values()->all(),
            'inalambricos' => $inalambricos->map(fn ($a) => $this->wifi->enlace($a))->values()->all(),
            'agregados' => $agregados,
            'puede_editar' => $usuario->tienePermisoEn('direccionamiento.gestionar', Ambiente::NIVEL, $ambiente->id),
        ];
    }

    /**
     * Posiciones y equipos agregados; el dibujo no cambia VLAN ni IP (RF-25).
     *
     * @param  list<int>|null  $agregados  null: se conservan los guardados.
     */
    public function guardar(Ambiente $ambiente, array $posiciones, int $version, Usuario $autor, ?array $agregados = null): void
    {
        DB::transaction(function () use ($ambiente, $posiciones, $version, $autor, $agregados) {
            $diagrama = Diagrama::firstOrCreate(['ambiente_id' => $ambiente->id, 'tipo' => 'logico']);
            $diagrama = Diagrama::lockForUpdate()->findOrFail($diagrama->id);
            abort_if(
                $diagrama->version_bloqueo !== $version,
                409,
                'Otro usuario guardó este diagrama mientras lo editaba. Se cargó la versión actual: repita sus cambios.',
            );
            $diagrama->forceFill([
                'disposicion' => [
                    'posiciones' => collect($posiciones)->map(fn ($p) => ['x' => (int) $p['x'], 'y' => (int) $p['y']])->all(),
                    'agregados' => array_values(array_unique(array_map('intval', $agregados ?? $diagrama->disposicion['agregados'] ?? []))),
                ],
                'version_bloqueo' => $diagrama->version_bloqueo + 1,
                'actualizado_por' => $autor->id,
            ])->save();
        });
    }

    /**
     * @param  array<int|string, array{x: int, y: int}>  $posiciones
     * @return array<string, mixed>
     */
    private function nodo(Dispositivo $d, bool $externo, bool $visible, array $posiciones): array
    {
        $posicion = $posiciones[$d->id] ?? null;
        $tipo = $d->modelo->tipo;

        return [
            'id' => $d->id,
            'nombre' => $visible ? $d->nombre : 'Equipo de otro ámbito',
            'estado' => $d->estado,
            'tipo' => ['nombre' => $tipo->nombre, 'icono' => $tipo->icono],
            'externo' => $externo,
            'visible' => $visible,
            'ubicacion' => $externo && $visible ? "{$d->ambiente->piso->edificio->nombre} / {$d->ambiente->piso->nombre} / {$d->ambiente->nombre}" : null,
            'ip' => $visible ? ($this->ips[$d->id]['ip'] ?? null) : null,
            'ip_origen' => $visible ? ($this->ips[$d->id]['origen'] ?? null) : null,
            'vlan' => $visible ? ($this->ips[$d->id]['vlan'] ?? null) : null,
            'x' => $posicion['x'] ?? null,
            'y' => $posicion['y'] ?? null,
        ];
    }
}
