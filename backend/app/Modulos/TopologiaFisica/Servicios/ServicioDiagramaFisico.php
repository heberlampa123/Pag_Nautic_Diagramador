<?php

namespace App\Modulos\TopologiaFisica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;
use App\Modulos\TopologiaFisica\Modelos\TrazoCable;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedIp;
use App\Modulos\TopologiaLogica\Servicios\ServicioVlanCables;
use App\Modulos\TopologiaLogica\Servicios\ServicioWifi;
use Illuminate\Support\Collection;

/**
 * Topología física de un piso (RF-20, análisis 10.1): sus equipos y los de otros pisos
 * a los que están conectados (atenuados), con los cables vigentes.
 */
class ServicioDiagramaFisico
{
    /** Núcleo arriba, distribución en medio, pasivos y finales abajo (análisis 10.1). */
    private const NUCLEO = ['Router', 'Firewall'];

    /** IP de cada equipo según la red (DHCP, estática, APIPA o de fábrica). @var array<int, array<string, mixed>> */
    private array $ips = [];

    public function __construct(
        private ServicioAccesoInfraestructura $acceso,
        private ServicioWifi $wifi,
        private ServicioRedIp $red,
        private ServicioAmbitos $ambitos,
        private ServicioVlanCables $vlanCables,
    ) {}

    /**
     * Topología de todo un piso: los equipos de los ambientes que el usuario ve, agrupados por ambiente,
     * más los de otros pisos a los que están conectados. Cada equipo se dibuja donde está en el plano.
     */
    public function diagramaPiso(Piso $piso, Usuario $usuario): array
    {
        $ambientes = $piso->ambientes()->whereNull('dado_de_baja_en')->orderBy('nombre')->get();
        $this->ambitos->recordarPadres(Ambiente::NIVEL, $ambientes->pluck('piso_id', 'id')->all());
        $ambientes = $ambientes->filter(fn (Ambiente $a) => $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $a->id))->values();
        $ids = $ambientes->pluck('id');
        [$dispositivos, $conexiones] = $this->contenido($ids);
        $this->ips = $this->red->calcular();
        $vlans = $this->vlanCables->deConexiones($conexiones->pluck('id'));

        return [
            'piso' => ['id' => $piso->id, 'nombre' => $piso->nombre, 'edificio_id' => $piso->edificio_id],
            'ambientes' => $ambientes->map(fn (Ambiente $a) => ['id' => $a->id, 'nombre' => $a->nombre])->all(),
            'puede_conectar' => $usuario->tienePermiso('conexiones.gestionar'),
            'nodos' => $dispositivos->map(fn (Dispositivo $d) => $this->nodo($d, ! $ids->contains($d->ambiente_id), $usuario))->values()->all(),
            'cables' => $conexiones->map(fn (Conexion $c) => $this->cable($c, $vlans[$c->id] ?? null))->values()->all(),
            'referencias_ap' => $this->referencias($dispositivos),
            // Clientes conectados por Wi-Fi a un router o AP (línea punteada, sin puertos).
            'inalambricos' => $this->wifi->enlacesEntre($dispositivos->keys()),
            'trazos' => (object) TrazoCable::deVista('piso:'.$piso->id),
            'puede_moldear' => self::puedeMoldearPiso($usuario, $piso),
        ];
    }

    /** Moldear los cables de la topología del piso: quien puede mover equipos en el piso. */
    public static function puedeMoldearPiso(Usuario $usuario, Piso $piso): bool
    {
        return $usuario->tienePermisoEn('conexiones.gestionar', Piso::NIVEL, $piso->id)
            || $usuario->tienePermisoEn('dispositivos.operar', Piso::NIVEL, $piso->id);
    }

    /**
     * Equipos de los ambientes dados (sin racks, que no tienen puertos) y los conectados a ellos, con los cables vigentes.
     *
     * @param  Collection<int, int>  $ambientes
     * @return array{0: Collection<int, Dispositivo>, 1: Collection<int, Conexion>}
     */
    private function contenido(Collection $ambientes): array
    {
        $propios = Dispositivo::whereIn('ambiente_id', $ambientes)->vigentes()
            ->whereHas('modelo.tipo', fn ($q) => $q->where('es_rack', false))->pluck('id');
        $conexiones = Conexion::vigentes()
            ->whereHas('extremos.interfaz', fn ($q) => $q->whereIn('dispositivo_id', $propios))
            ->with('tipoCable', 'categoriaCable', 'extremos.interfaz')
            ->orderBy('id')->get();
        $conectados = $conexiones->flatMap(fn (Conexion $c) => $c->extremos->map(fn (ExtremoConexion $e) => $e->interfaz->dispositivo_id));

        $ids = $propios->merge($conectados)->unique()->values();
        $dispositivos = Dispositivo::whereIn('id', $ids)->whereNotNull('ambiente_id')->vigentes()
            ->with([
                'modelo.tipo.categoria', 'ambiente.piso.edificio',
                'interfaces' => fn ($q) => $q->where('clase', 'fisica')->orderBy('posicion')->orderBy('nombre'),
                'interfaces.extremos' => fn ($q) => $q->where('activo', true),
            ])
            // Orden fijo: los dobleces de cada cable se guardan desde su primer equipo.
            ->orderBy('id')->get()->keyBy('id');

        return [$dispositivos, $conexiones];
    }

    /** Un AP referenciado a un switch: línea punteada, sin ocupar puertos (RN-32). */
    private function referencias(Collection $dispositivos): array
    {
        return $dispositivos->filter(fn (Dispositivo $d) => $d->ap_referencia_id && $dispositivos->has($d->ap_referencia_id))
            ->map(fn (Dispositivo $d) => ['ap_id' => $d->id, 'switch_id' => $d->ap_referencia_id])->values()->all();
    }

    private function nodo(Dispositivo $d, bool $externo, Usuario $usuario): array
    {
        $tipo = $d->modelo->tipo;
        // Fuera del ámbito de quien consulta: se ve que existe, no sus datos (RN-27).
        $visible = ! $externo || $this->acceso->puedeVer($usuario, Ambiente::NIVEL, $d->ambiente_id);

        return [
            'id' => $d->id,
            'nombre' => $visible ? $d->nombre : 'Equipo de otro ámbito',
            'codigo_interno' => $visible ? $d->codigo_interno : null,
            'ip' => $visible ? ($this->ips[$d->id]['ip'] ?? null) : null,
            'ip_origen' => $visible ? ($this->ips[$d->id]['origen'] ?? null) : null,
            'vlan' => $visible ? ($this->ips[$d->id]['vlan'] ?? null) : null,
            'estado' => $d->estado,
            'tipo' => ['nombre' => $tipo->nombre, 'icono' => $tipo->icono, 'es_pasivo' => $tipo->es_pasivo],
            'nivel' => match (true) {
                in_array($tipo->nombre, self::NUCLEO, true) => 0,
                $tipo->categoria->nombre === 'Redes y comunicaciones' && ! $tipo->es_pasivo => 1,
                $tipo->es_pasivo => 2,
                default => 3,
            },
            'externo' => $externo,
            'visible' => $visible,
            'ambiente_id' => $d->ambiente_id,
            // Montado en un rack: en el plano se dibuja junto a él.
            'rack_id' => $d->rack_id,
            'ubicacion' => $visible ? $this->ubicacion($d->ambiente) : null,
            // Cada puerto físico con su ocupación, para el panel de detalles del equipo.
            'puertos' => $visible ? $d->interfaces->map(fn ($i) => [
                'id' => $i->id,
                'nombre' => $i->nombre,
                'medio' => $i->medio,
                'habilitada' => $i->habilitada,
                'tiene_caras' => $i->tiene_caras,
                'caras_ocupadas' => $i->extremos->pluck('cara')->values()->all(),
            ])->values()->all() : [],
        ];
    }

    /** @param  array<string, mixed>|null  $vlan */
    private function cable(Conexion $c, ?array $vlan): array
    {
        [$a, $b] = $c->extremos->all();
        $extremo = fn (ExtremoConexion $e) => ['dispositivo_id' => $e->interfaz->dispositivo_id, 'interfaz_id' => $e->interfaz_id, 'puerto' => $e->interfaz->nombre, 'cara' => $e->cara];

        return [
            'id' => $c->id,
            'a' => $extremo($a),
            'b' => $extremo($b),
            'tipo' => $c->tipoCable->nombre,
            'medio' => $c->tipoCable->medio,
            'categoria' => $c->categoriaCable?->nombre,
            'tramo' => $c->tramo,
            'etiqueta' => $c->etiqueta,
            'longitud_m' => $c->longitud_m === null ? null : (float) $c->longitud_m,
            'incompleta' => $c->estaIncompleta(),
            // Color real del cable, si se anotó, y la VLAN que lleva según sus puertos.
            'color' => $c->color,
            'vlan' => $vlan,
        ];
    }

    private function ubicacion(Ambiente $a): string
    {
        return "{$a->piso->edificio->nombre} / {$a->piso->nombre} / {$a->nombre}";
    }
}
