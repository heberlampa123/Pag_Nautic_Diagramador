<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Servicios\ServicioConexiones;
use App\Modulos\TopologiaLogica\Modelos\AsociacionInalambrica;
use App\Modulos\TopologiaLogica\Modelos\ConcesionDhcp;
use App\Modulos\TopologiaLogica\Modelos\EnlaceLogico;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambios de ubicación, estado y custodio, cada uno con su motivo y su evento (RF-14, RF-16, RN-10).
 */
class ServicioCicloVida
{
    public function __construct(
        private ServicioDispositivos $dispositivos,
        private ServicioNomenclatura $nomenclatura,
        private ServicioConexiones $conexiones,
    ) {}

    /**
     * Lleva el dispositivo a un ambiente y, si se indica, a un rack de ese ambiente (RN-27).
     * Si es un rack, sus equipos montados van con él.
     */
    public function cambiarUbicacion(Dispositivo $dispositivo, array $datos, Usuario $autor): Dispositivo
    {
        $this->dispositivos->exigirVigente($dispositivo);

        return DB::transaction(function () use ($dispositivo, $datos, $autor) {
            $actual = Dispositivo::with('modelo.tipo', 'rack')->lockForUpdate()->findOrFail($dispositivo->id);
            $origen = $actual->ambiente_id;
            $rackAntes = $this->dispositivos->montaje($actual);

            // Un rack con cables cambia de ambiente dentro de su piso (con motivo, como cualquier equipo);
            // a otro piso solo va con todos los puertos de sus equipos desocupados.
            if ($actual->modelo->tipo->es_rack && $this->cambiaDePiso($origen, (int) $datos['ambiente_id']) && $this->rackConectado($actual)) {
                $this->rechazar('ambiente_id', "{$actual->nombre} tiene equipos con puertos conectados: desconéctelos antes de llevarlo a otro piso.");
            }
            $actual->ambiente_id = (int) $datos['ambiente_id'];
            $this->dispositivos->ubicarEnRack($actual, $datos);
            if ($actual->isDirty('ambiente_id')) {
                // La posición en el plano es relativa al ambiente (RF-35): la nueva llega desde el plano o se recoloca.
                $actual->forceFill(['plano_x' => $datos['plano_x'] ?? null, 'plano_y' => isset($datos['plano_x']) ? ($datos['plano_y'] ?? null) : null]);
            }
            if (! $actual->isDirty()) {
                $this->rechazar('ambiente_id', 'El dispositivo ya está en esa ubicación.');
            }
            $actual->save();
            $this->registrarTraslado($actual, $origen, $datos['motivo'], $autor, [
                'rack_anterior' => $rackAntes, 'rack_nuevo' => $this->dispositivos->montaje($actual->load('rack')),
            ]);

            if ($actual->modelo->tipo->es_rack && $origen !== $actual->ambiente_id) {
                foreach ($actual->montados()->lockForUpdate()->get() as $montado) {
                    $montado->forceFill(['ambiente_id' => $actual->ambiente_id])->save();
                    $this->registrarTraslado($montado, $origen, "Traslado del rack {$actual->nombre}: {$datos['motivo']}", $autor, [
                        'rack_anterior' => $this->dispositivos->montaje($montado), 'rack_nuevo' => $this->dispositivos->montaje($montado),
                    ]);
                }
            }

            return $actual;
        });
    }

    /**
     * Ubica un equipo «por ubicar» al soltarlo en un ambiente del diagramador: toma ese ambiente, su lugar
     * en el plano, el nombre de la nomenclatura y pasa de «En almacén» a «En uso».
     *
     * Con rack_id, además lo monta en ese rack del mismo ambiente (vista del rack), en la misma transacción.
     *
     * @param  array{ambiente_id: int, plano_x?: int|null, plano_y?: int|null, rack_id?: int|null, posicion_rack_u?: int|null, unidades_rack?: int|null}  $datos
     */
    public function ubicar(Dispositivo $dispositivo, array $datos, Usuario $autor): Dispositivo
    {
        $this->dispositivos->exigirVigente($dispositivo);

        return DB::transaction(function () use ($dispositivo, $datos, $autor) {
            $actual = Dispositivo::with('modelo.tipo')->lockForUpdate()->findOrFail($dispositivo->id);
            if ($actual->ambiente_id !== null) {
                $this->rechazar('ambiente_id', 'El equipo ya está ubicado: arrástrelo para trasladarlo.');
            }
            $ambiente = Ambiente::findOrFail($datos['ambiente_id']);
            $tipo = $actual->modelo->tipo;
            $anterior = $actual->estado;
            $actual->forceFill([
                'ambiente_id' => $ambiente->id,
                'nombre' => $this->nomenclatura->proponer($this->nomenclatura->objetivoDe($tipo), $ambiente, $tipo),
                'estado' => $anterior === Dispositivo::EN_ALMACEN ? Dispositivo::EN_USO : $anterior,
                'plano_x' => isset($datos['plano_x'], $datos['plano_y']) ? (int) $datos['plano_x'] : null,
                'plano_y' => isset($datos['plano_x'], $datos['plano_y']) ? (int) $datos['plano_y'] : null,
            ]);
            if (isset($datos['rack_id'])) {
                $this->dispositivos->ubicarEnRack($actual, $datos);
            }
            $actual->save();
            $this->registrarTraslado($actual, null, 'Ubicado desde el diagramador', $autor, ['nombre' => $actual->nombre]);
            if ($anterior !== $actual->estado) {
                $actual->eventos()->create([
                    'tipo_evento' => 'cambio_estado',
                    'estado_anterior' => $anterior,
                    'estado_nuevo' => $actual->estado,
                    'motivo' => 'Ubicado desde el diagramador',
                    'realizado_por' => $autor->id,
                    'ocurrido_en' => now(),
                ]);
            }

            return $actual;
        });
    }

    /**
     * Lo contrario de ubicar: quita el equipo del diagrama (por ejemplo, si se colocó en el piso equivocado) y lo
     * devuelve al almacén, «por ubicar». Desconecta sus cables, que quedan en el historial, y libera su IP y su Wi-Fi.
     * Queda sin custodio: quien lo tenía a cargo era del lugar que deja (por ejemplo, otro edificio).
     */
    public function devolverAlmacen(Dispositivo $dispositivo, ?string $motivo, Usuario $autor): Dispositivo
    {
        $this->dispositivos->exigirVigente($dispositivo);
        $motivo = $motivo ?: 'Quitado del diagrama';

        return DB::transaction(function () use ($dispositivo, $motivo, $autor) {
            $actual = Dispositivo::with('modelo.tipo', 'rack')->lockForUpdate()->findOrFail($dispositivo->id);
            if ($actual->ambiente_id === null) {
                $this->rechazar('dispositivo', 'El equipo ya está en el almacén.');
            }
            if ($actual->modelo->tipo->es_rack && $actual->montados()->exists()) {
                $this->rechazar('dispositivo', "{$actual->nombre} tiene equipos montados: desmóntelos o quítelos primero.");
            }

            $interfaces = $actual->interfaces()->pluck('id');
            $cables = Conexion::vigentes()->whereHas('extremos', fn ($q) => $q->whereIn('interfaz_id', $interfaces))->get();
            if ($cables->isNotEmpty() && ! $autor->can('conectar', $actual)) {
                $this->rechazar('dispositivo', "{$actual->nombre} tiene cables conectados: un encargado de red debe desconectarlos primero.");
            }
            foreach ($cables as $cable) {
                $this->conexiones->desconectar($cable, $motivo, $autor);
            }
            EnlaceLogico::whereIn('interfaz_a_id', $interfaces)->orWhereIn('interfaz_b_id', $interfaces)->get()->each->delete();
            AsociacionInalambrica::where('dispositivo_id', $actual->id)->get()->each->delete();
            ConcesionDhcp::where('dispositivo_id', $actual->id)->delete();

            $origen = $actual->ambiente_id;
            $anterior = $actual->estado;
            $custodio = $actual->custodio_id;
            $datos = [
                'nombre' => $actual->nombre,
                'rack_anterior' => $this->dispositivos->montaje($actual),
                'ip_anterior' => $actual->direccion_ip,
                'cables_desconectados' => $cables->count(),
            ];
            $this->liberar($actual);
            $actual->forceFill([
                'ambiente_id' => null, 'nombre' => $actual->codigo_interno, 'custodio_id' => null,
                // En mantenimiento o averiado conserva su estado, igual que al ubicarlo.
                'estado' => $anterior === Dispositivo::EN_USO ? Dispositivo::EN_ALMACEN : $anterior,
                'rack_id' => null, 'posicion_rack_u' => null, 'unidades_rack' => null, 'plano_x' => null, 'plano_y' => null,
                'ap_referencia_id' => null, 'modo_ip' => 'dhcp', 'direccion_ip' => null, 'prefijo_ip' => null,
                'puerta_enlace_ip' => null, 'dns_ip' => null, 'modo_ipv6' => 'ninguna', 'direccion_ipv6' => null,
                'prefijo_ipv6' => null, 'puerta_enlace_ipv6' => null,
            ])->save();
            Dispositivo::where('ap_referencia_id', $actual->id)->get()->each(fn (Dispositivo $ap) => $ap->forceFill(['ap_referencia_id' => null])->save());

            $this->registrarTraslado($actual, $origen, $motivo, $autor, $datos);
            if ($anterior !== $actual->estado) {
                $actual->eventos()->create([
                    'tipo_evento' => 'cambio_estado',
                    'estado_anterior' => $anterior,
                    'estado_nuevo' => $actual->estado,
                    'motivo' => $motivo,
                    'realizado_por' => $autor->id,
                    'ocurrido_en' => now(),
                ]);
            }

            if ($custodio !== null) {
                $actual->eventos()->create([
                    'tipo_evento' => 'cambio_custodio',
                    'custodio_anterior_id' => $custodio,
                    'custodio_nuevo_id' => null,
                    'motivo' => $motivo,
                    'realizado_por' => $autor->id,
                    'ocurrido_en' => now(),
                ]);
            }

            return $actual->unsetRelation('rack')->unsetRelation('ambiente')->unsetRelation('custodio');
        });
    }

    /**
     * Solo las transiciones de la RN-33. La baja es final: desmonta el equipo y libera
     * sus conexiones, direcciones IP y VLAN, conservando su historial (RN-11, RN-37).
     */
    public function cambiarEstado(Dispositivo $dispositivo, array $datos, Usuario $autor): Dispositivo
    {
        $this->dispositivos->exigirVigente($dispositivo);

        return DB::transaction(function () use ($dispositivo, $datos, $autor) {
            $actual = Dispositivo::with('modelo.tipo', 'rack')->lockForUpdate()->findOrFail($dispositivo->id);
            $anterior = $actual->estado;
            $nuevo = $datos['estado'];
            if (! in_array($nuevo, Dispositivo::TRANSICIONES[$anterior], true)) {
                $posibles = collect(Dispositivo::TRANSICIONES[$anterior])->map(fn ($e) => Dispositivo::ETIQUETAS_ESTADO[$e])->join(', ', ' o ');
                $this->rechazar('estado', 'De «'.Dispositivo::ETIQUETAS_ESTADO[$anterior]."» solo puede pasar a {$posibles}.");
            }

            $extra = [];
            if ($nuevo === Dispositivo::DADO_DE_BAJA) {
                if ($actual->modelo->tipo->es_rack && $actual->montados()->exists()) {
                    $this->rechazar('estado', 'Tiene equipos montados: desmóntelos o trasládelos primero.');
                }
                $extra = ['rack_anterior' => $this->dispositivos->montaje($actual), ...$this->liberar($actual)];
                $actual->forceFill([
                    'rack_id' => null, 'posicion_rack_u' => null, 'unidades_rack' => null,
                    'referencia_baja' => $datos['referencia_baja'] ?? null,
                ]);
            }
            $actual->estado = $nuevo;
            $actual->save();
            $actual->eventos()->create([
                'tipo_evento' => 'cambio_estado',
                'estado_anterior' => $anterior,
                'estado_nuevo' => $nuevo,
                'motivo' => $datos['motivo'],
                'datos' => $extra ?: null,
                'realizado_por' => $autor->id,
                'ocurrido_en' => now(),
            ]);

            return $actual;
        });
    }

    public function cambiarCustodio(Dispositivo $dispositivo, array $datos, Usuario $autor): Dispositivo
    {
        $this->dispositivos->exigirVigente($dispositivo);

        return DB::transaction(function () use ($dispositivo, $datos, $autor) {
            $actual = Dispositivo::lockForUpdate()->findOrFail($dispositivo->id);
            $anterior = $actual->custodio_id;
            $nuevo = isset($datos['custodio_id']) ? (int) $datos['custodio_id'] : null;
            if ($anterior === $nuevo) {
                $this->rechazar('custodio_id', $nuevo ? 'Ya está a cargo de ese custodio.' : 'Ya está sin custodio.');
            }
            $actual->forceFill(['custodio_id' => $nuevo])->save();
            $actual->eventos()->create([
                'tipo_evento' => 'cambio_custodio',
                'custodio_anterior_id' => $anterior,
                'custodio_nuevo_id' => $nuevo,
                'motivo' => $datos['motivo'],
                'realizado_por' => $autor->id,
                'ocurrido_en' => now(),
            ]);

            return $actual;
        });
    }

    private function registrarTraslado(Dispositivo $dispositivo, ?int $origen, string $motivo, Usuario $autor, array $datos): void
    {
        $dispositivo->eventos()->create([
            'tipo_evento' => 'cambio_ubicacion',
            'ambiente_origen_id' => $origen,
            'ambiente_destino_id' => $dispositivo->ambiente_id,
            'motivo' => $motivo,
            'datos' => $datos,
            'realizado_por' => $autor->id,
            'ocurrido_en' => now(),
        ]);
    }

    private function cambiaDePiso(?int $origen, int $destino): bool
    {
        return $origen !== null && Ambiente::whereKey($origen)->value('piso_id') !== Ambiente::whereKey($destino)->value('piso_id');
    }

    /** ¿Algún equipo montado en el rack tiene un cable vigente en sus puertos? */
    private function rackConectado(Dispositivo $rack): bool
    {
        return DB::table('extremos_conexion')
            ->join('conexiones', 'conexiones.id', '=', 'extremos_conexion.conexion_id')
            ->join('interfaces', 'interfaces.id', '=', 'extremos_conexion.interfaz_id')
            ->join('dispositivos', 'dispositivos.id', '=', 'interfaces.dispositivo_id')
            ->whereNull('conexiones.fin_en')
            ->where('dispositivos.rack_id', $rack->id)
            ->exists();
    }

    /**
     * Cierra sus conexiones vigentes y quita sus IP y VLAN (RN-11).
     *
     * @return array{conexiones_cerradas: int, ip_liberadas: int}
     */
    private function liberar(Dispositivo $dispositivo): array
    {
        $interfaces = DB::table('interfaces')->where('dispositivo_id', $dispositivo->id)->pluck('id');
        $conexiones = DB::table('extremos_conexion')->whereIn('interfaz_id', $interfaces)->pluck('conexion_id')->unique();
        $cerradas = DB::table('conexiones')->whereIn('id', $conexiones)->whereNull('fin_en')
            ->update(['fin_en' => now(), 'motivo_fin' => "Baja de {$dispositivo->codigo_interno}", 'updated_at' => now()]);
        DB::table('extremos_conexion')->whereIn('conexion_id', $conexiones)->update(['activo' => false]);
        $ips = DB::table('asignaciones_ip')->whereIn('interfaz_id', $interfaces)->delete();
        DB::table('interfaz_vlan')->whereIn('interfaz_id', $interfaces)->delete();
        DB::table('interfaces')->whereIn('id', $interfaces)
            ->update(['modo_puerto' => null, 'vlan_acceso_id' => null, 'vlan_nativa_id' => null, 'vlan_id' => null]);

        return ['conexiones_cerradas' => $cerradas, 'ip_liberadas' => $ips];
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
