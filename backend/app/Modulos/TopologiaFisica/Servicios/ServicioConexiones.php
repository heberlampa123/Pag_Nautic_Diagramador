<?php

namespace App\Modulos\TopologiaFisica\Servicios;

use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Recursos\InterfazRedRecurso;
use App\Modulos\TopologiaLogica\Servicios\ServicioRedIp;
use App\Modulos\TopologiaLogica\Servicios\ServicioVlanCables;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Conexiones físicas (RF-18, RF-19, RF-38, CU-09):
 * primero el cable, luego un puerto libre, habilitado y compatible de cada equipo.
 */
class ServicioConexiones
{
    /** Equipos cuyos puertos se asignan a VLAN. */
    private const CON_VLAN = ['switch', 'router', 'firewall', 'access_point'];

    public function __construct(private ServicioNomenclatura $nomenclatura, private ServicioVlanCables $vlanCables) {}

    /**
     * Puertos físicos del equipo con lo que les falta para conectarse (RN-44).
     *
     * @return list<array<string, mixed>>
     */
    public function puertos(Dispositivo $dispositivo, ?TipoCable $cable, ?string $tramo): array
    {
        $ocupadas = $this->carasOcupadas($dispositivo->interfaces()->pluck('id'));
        $funciones = ServicioRedIp::funcionesPuertos($dispositivo);
        $destinos = $this->destinos($ocupadas);
        $cables = collect($ocupadas)->flatten()->unique();
        $vlans = $this->vlanCables->deConexiones($cables);
        $colores = Conexion::whereIn('id', $cables)->pluck('color', 'id');
        $conVlan = in_array($dispositivo->modelo->tipo->icono, self::CON_VLAN, true);

        return $dispositivo->interfaces()->where('clase', 'fisica')->orderBy('posicion')->orderBy('nombre')
            ->with(['vlanAcceso', 'vlanNativa', 'vlansPermitidas', 'agregacion.vlanAcceso', 'agregacion.vlanNativa', 'agregacion.vlansPermitidas'])->get()
            ->map(function (Interfaz $i) use ($ocupadas, $cable, $tramo, $funciones, $destinos, $vlans, $colores, $conVlan) {
                $caras = $i->tiene_caras ? ['frontal', 'posterior'] : ['unica'];
                $libres = array_values(array_filter($caras, fn ($c) => ! isset($ocupadas[$i->id][$c])));
                $motivo = match (true) {
                    ! $i->habilitada => 'Inhabilitado',
                    $cable !== null && $i->medio !== $cable->medio => 'Medio '.$i->medio,
                    $libres === [] => 'Ocupado',
                    default => null,
                };
                $propuesta = $i->tiene_caras ? $this->caraPropuesta($tramo) : 'unica';

                return [
                    'id' => $i->id,
                    'nombre' => $i->nombre,
                    'medio' => $i->medio,
                    'funcion' => $funciones[$i->id] ?? null,
                    'admite_vlan' => $conVlan && $i->admiteVlan() && $i->agregacion_id === null,
                    'vlan' => $this->vlanPuerto($i->agregacion ?? $i),
                    'tiene_caras' => $i->tiene_caras,
                    'caras_libres' => $libres,
                    'cara_propuesta' => in_array($propuesta, $libres, true) ? $propuesta : ($libres[0] ?? null),
                    'disponible' => $motivo === null,
                    'motivo' => $motivo,
                    // Cables que tiene el puerto (uno por cara) y hacia dónde van, para desconectarlos desde el rack.
                    'conexiones' => collect($ocupadas[$i->id] ?? [])
                        ->map(fn ($conexion, $cara) => [
                            'id' => $conexion,
                            'cara' => $cara,
                            'hacia' => $destinos[$conexion][$i->id] ?? null,
                            'color' => $colores[$conexion] ?? null,
                            'vlan' => $vlans[$conexion] ?? null,
                        ])
                        ->values()->all(),
                ];
            })->values()->all();
    }

    /**
     * Guarda la conexión en cuanto se eligen los dos puertos; el resto del cable es opcional.
     *
     * @param  array{tipo_cable_id: int, a: array{interfaz_id: int, cara?: string|null}, b: array{interfaz_id: int, cara?: string|null}}  $datos
     */
    public function conectar(array $datos, Usuario $autor, ?string $motivo = null): Conexion
    {
        return DB::transaction(function () use ($datos, $autor, $motivo) {
            $cable = TipoCable::findOrFail($datos['tipo_cable_id']);
            $interfaces = Interfaz::with('dispositivo.ambiente')
                ->whereIn('id', [$datos['a']['interfaz_id'], $datos['b']['interfaz_id']])
                ->lockForUpdate()->get()->keyBy('id');
            $a = $interfaces->get($datos['a']['interfaz_id']) ?? $this->rechazar('a.interfaz_id', 'El puerto de origen no existe.');
            $b = $interfaces->get($datos['b']['interfaz_id']) ?? $this->rechazar('b.interfaz_id', 'El puerto de destino no existe.');

            if ($a->dispositivo_id === $b->dispositivo_id) {
                $this->rechazar('b.interfaz_id', 'No se conecta un dispositivo consigo mismo.');
            }
            $this->exigirPermiso($autor, $a->dispositivo, $b->dispositivo);
            $tramo = $datos['tramo'] ?? null;
            $caraA = $this->validarExtremo('a', $a, $cable, $datos['a']['cara'] ?? null, $tramo);
            $caraB = $this->validarExtremo('b', $b, $cable, $datos['b']['cara'] ?? null, $tramo);

            $conexion = new Conexion($this->datosCable($datos, $cable));
            $conexion->forceFill(['tipo_cable_id' => $cable->id, 'creado_por' => $autor->id, 'inicio_en' => now()])->save();
            try {
                $conexion->extremos()->createMany([
                    ['interfaz_id' => $a->id, 'cara' => $caraA, 'extremo' => 'a'],
                    ['interfaz_id' => $b->id, 'cara' => $caraB, 'extremo' => 'b'],
                ]);
            } catch (UniqueConstraintViolationException) {
                $this->rechazar('a.interfaz_id', 'Otro usuario acaba de ocupar uno de los puertos. Elija otro.');
            }

            foreach ([[$a, $caraA, $b, $caraB], [$b, $caraB, $a, $caraA]] as [$propio, $cara, $otro, $caraOtro]) {
                $this->evento($propio->dispositivo, 'conexion', $autor, $motivo, [
                    'conexion_id' => $conexion->id,
                    'puerto' => $this->puerto($propio, $cara),
                    'otro_dispositivo' => $otro->dispositivo->nombre,
                    'otro_puerto' => $this->puerto($otro, $caraOtro),
                    'cable' => $cable->nombre,
                ]);
            }

            return $conexion;
        });
    }

    /** Categoría, tramo, etiqueta, longitud y si es cruzado (CU-09, paso 7). */
    public function completar(Conexion $conexion, array $datos, Usuario $autor): Conexion
    {
        $this->exigirVigente($conexion);
        $this->exigirPermiso($autor, ...$this->dispositivos($conexion));
        $conexion->fill($this->datosCable($datos, $conexion->tipoCable))->save();

        return $conexion;
    }

    /**
     * Anota el color real de los cables de un enlace; null vuelve al de su tipo.
     *
     * @param  list<int>  $ids
     */
    public function colorear(array $ids, ?string $color, Usuario $autor): void
    {
        DB::transaction(function () use ($ids, $color, $autor) {
            foreach (Conexion::with('extremos.interfaz.dispositivo')->whereIn('id', $ids)->lockForUpdate()->get() as $conexion) {
                $this->exigirVigente($conexion);
                $this->exigirPermiso($autor, ...$this->dispositivos($conexion));
                $conexion->fill(['color' => $color ? strtolower($color) : null])->save();
            }
        });
    }

    /** Pasa al historial con su fecha de fin y el motivo, si se indica (RF-38, RN-31). */
    public function desconectar(Conexion $conexion, ?string $motivo, Usuario $autor): Conexion
    {
        return DB::transaction(function () use ($conexion, $motivo, $autor) {
            $actual = Conexion::with('extremos.interfaz.dispositivo', 'tipoCable')->lockForUpdate()->findOrFail($conexion->id);
            $this->exigirVigente($actual);
            $this->exigirPermiso($autor, ...$this->dispositivos($actual));

            $actual->forceFill(['fin_en' => now(), 'motivo_fin' => $motivo])->save();
            $actual->extremos()->update(['activo' => false]);
            [$a, $b] = $actual->extremos->all();
            foreach ([[$a, $b], [$b, $a]] as [$propio, $otro]) {
                $this->evento($propio->interfaz->dispositivo, 'desconexion', $autor, $motivo, [
                    'conexion_id' => $actual->id,
                    'puerto' => $this->puerto($propio->interfaz, $propio->cara),
                    'otro_dispositivo' => $otro->interfaz->dispositivo->nombre,
                    'otro_puerto' => $this->puerto($otro->interfaz, $otro->cara),
                    'cable' => $actual->tipoCable->nombre,
                ]);
            }

            return $actual;
        });
    }

    /** Cierra la conexión y registra la nueva en una sola operación (RF-38). */
    public function reemplazar(Conexion $conexion, array $datos, ?string $motivo, Usuario $autor): Conexion
    {
        return DB::transaction(function () use ($conexion, $datos, $motivo, $autor) {
            $texto = $motivo ? "Reemplazo: {$motivo}" : 'Reemplazo';
            $this->desconectar($conexion, $texto, $autor);

            return $this->conectar($datos, $autor, $texto);
        });
    }

    /** Etiqueta según la convención de cables, en el ambiente del extremo «a» (RF-46). */
    public function etiquetaPropuesta(Conexion $conexion): string
    {
        $origen = $conexion->extremos()->with('interfaz.dispositivo.ambiente')->firstOrFail()->interfaz->dispositivo->ambiente;

        return $this->nomenclatura->proponer('cable', $origen);
    }

    /** @return array{0: Dispositivo, 1: Dispositivo} */
    public function dispositivos(Conexion $conexion): array
    {
        $conexion->loadMissing('extremos.interfaz.dispositivo');

        return $conexion->extremos->map(fn (ExtremoConexion $e) => $e->interfaz->dispositivo)->all();
    }

    /** RN-43: cara posterior para horizontal y troncal; frontal para parcheo. */
    public function caraPropuesta(?string $tramo): string
    {
        return $tramo === 'parcheo' ? 'frontal' : 'posterior';
    }

    /** RN-18: permiso en el ámbito de ambos equipos (o permiso excepcional). */
    private function exigirPermiso(Usuario $autor, Dispositivo ...$dispositivos): void
    {
        foreach ($dispositivos as $d) {
            if (! $autor->can('conectar', $d)) {
                throw new AuthorizationException("No tiene permiso para conectar en el ámbito de {$d->nombre}: solicite un permiso excepcional.");
            }
        }
    }

    /** RN-05, RN-06, RN-44: físico, del equipo vigente, habilitado, del mismo medio y con la cara libre. */
    private function validarExtremo(string $lado, Interfaz $interfaz, TipoCable $cable, ?string $cara, ?string $tramo): string
    {
        $campo = "{$lado}.interfaz_id";
        $nombre = "{$interfaz->dispositivo->nombre} {$interfaz->nombre}";
        if ($interfaz->dispositivo->estaDadoDeBaja()) {
            $this->rechazar($campo, "{$interfaz->dispositivo->nombre} está dado de baja.");
        }
        if ($interfaz->clase !== 'fisica') {
            $this->rechazar($campo, "{$nombre} es una interfaz lógica: elija un puerto físico.");
        }
        if (! $interfaz->habilitada) {
            $this->rechazar($campo, "El puerto {$nombre} está inhabilitado.");
        }
        if ($interfaz->medio !== $cable->medio) {
            $this->rechazar($campo, "El puerto {$nombre} es de {$interfaz->medio} y el cable {$cable->nombre} es de {$cable->medio}.");
        }
        if ($interfaz->tiene_caras) {
            $cara ??= $this->caraPropuesta($tramo);
            if (! in_array($cara, ['frontal', 'posterior'], true)) {
                $this->rechazar("{$lado}.cara", 'Elija la cara frontal o posterior.');
            }
        } else {
            $cara = 'unica';
        }
        if (isset($this->carasOcupadas(collect([$interfaz->id]))[$interfaz->id][$cara])) {
            $this->rechazar($campo, "El puerto {$this->puerto($interfaz, $cara)} ya está ocupado.");
        }

        return $cara;
    }

    /** Modo y VLAN del puerto (de su agregación, si forma parte de una); null sin configurar. */
    private function vlanPuerto(Interfaz $i): ?array
    {
        return $i->modo_puerto === null ? null : [
            'modo' => $i->modo_puerto,
            'acceso' => InterfazRedRecurso::vlan($i->vlanAcceso),
            'nativa' => InterfazRedRecurso::vlan($i->vlanNativa),
            'permitidas' => $i->vlansPermitidas->map(fn ($v) => InterfazRedRecurso::vlan($v))->values()->all(),
        ];
    }

    /**
     * Otro extremo de cada cable: «SW-01 · Gi0/2».
     *
     * @param  array<int, array<string, int>>  $ocupadas
     * @return array<int, array<int, string>> conexión → interfaz propia → destino
     */
    private function destinos(array $ocupadas): array
    {
        $ids = collect($ocupadas)->flatten()->unique()->values();
        $destinos = [];
        ExtremoConexion::with('interfaz.dispositivo')->whereIn('conexion_id', $ids)->get()->groupBy('conexion_id')
            ->each(function (Collection $extremos, int $conexion) use (&$destinos) {
                foreach ($extremos as $propio) {
                    $otro = $extremos->first(fn ($e) => $e->id !== $propio->id);
                    if ($otro) {
                        $destinos[$conexion][$propio->interfaz_id] = $otro->interfaz->dispositivo->nombre.' · '.$this->puerto($otro->interfaz, $otro->cara);
                    }
                }
            });

        return $destinos;
    }

    /** @return array<int, array<string, int>> interfaz => cara => conexión */
    private function carasOcupadas(Collection $interfaces): array
    {
        $ocupadas = [];
        ExtremoConexion::whereIn('interfaz_id', $interfaces)->where('activo', true)->get(['interfaz_id', 'cara', 'conexion_id'])
            ->each(function ($e) use (&$ocupadas) {
                $ocupadas[$e->interfaz_id][$e->cara] = $e->conexion_id;
            });

        return $ocupadas;
    }

    private function datosCable(array $datos, TipoCable $cable): array
    {
        $propios = array_intersect_key($datos, array_flip(['categoria_cable_id', 'tramo', 'etiqueta', 'longitud_m', 'es_cruzado']));
        if (! empty($propios['categoria_cable_id']) && ! $cable->categorias()->whereKey($propios['categoria_cable_id'])->exists()) {
            $this->rechazar('categoria_cable_id', "La categoría no corresponde al cable {$cable->nombre}.");
        }

        return $propios;
    }

    private function puerto(Interfaz $interfaz, string $cara): string
    {
        return $interfaz->nombre.($cara === 'unica' ? '' : " ({$cara})");
    }

    private function evento(Dispositivo $dispositivo, string $tipo, Usuario $autor, ?string $motivo, array $datos): void
    {
        $dispositivo->eventos()->create([
            'tipo_evento' => $tipo,
            'motivo' => $motivo,
            'datos' => $datos,
            'realizado_por' => $autor->id,
            'ocurrido_en' => now(),
        ]);
    }

    private function exigirVigente(Conexion $conexion): void
    {
        if (! $conexion->estaVigente()) {
            $this->rechazar('conexion', 'La conexión ya fue desconectada y es parte del historial.');
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
