<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\PlantillaPuerto;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registro y edición de dispositivos (RF-10, RF-11, RF-37, RF-44) y su montaje en racks (RF-06, RF-12).
 * La ubicación, el estado y el custodio se fijan en el alta; después cambian con su evento (RN-10).
 * Cada operación sobre un rack bloquea su fila: así dos equipos no se montan a la vez en la misma U (RN-12).
 */
class ServicioDispositivos
{
    /** Datos propios que se editan sin evento. Los que no llegan quedan vacíos. */
    private const OPCIONALES = [
        'codigo_patrimonial' => null, 'numero_serie' => null, 'direccion_mac' => null, 'nombre_stack' => null,
        'fecha_adquisicion' => null, 'proveedor' => null, 'garantia_hasta' => null,
    ];

    public function registrar(array $datos, Usuario $autor): Dispositivo
    {
        $modelo = ModeloDispositivo::with('tipo.atributos', 'puertos')->findOrFail($datos['modelo_dispositivo_id']);
        $propios = $this->propios($datos);
        // Por ubicar: sin ambiente, en almacén y con su código como nombre provisional.
        $porUbicar = empty($datos['ambiente_id']);
        if ($porUbicar) {
            $propios['nombre'] = null;
            $datos = [...$datos, 'estado' => Dispositivo::EN_ALMACEN, 'rack_id' => null];
        }

        return $this->sinDuplicados($propios, $modelo->fabricante_id, null, fn () => DB::transaction(function () use ($datos, $propios, $modelo, $autor, $porUbicar) {
            $id = (int) DB::scalar("select nextval(pg_get_serial_sequence('dispositivos', 'id'))");
            $dispositivo = new Dispositivo($propios);
            $dispositivo->forceFill([
                'id' => $id,
                'codigo_interno' => 'EQ-'.Str::padLeft((string) $id, 4, '0'),
                ...($porUbicar ? ['nombre' => 'EQ-'.Str::padLeft((string) $id, 4, '0')] : []),
                'modelo_dispositivo_id' => $modelo->id,
                'fabricante_id' => $modelo->fabricante_id,
                'ambiente_id' => $porUbicar ? null : (int) $datos['ambiente_id'],
                'estado' => $datos['estado'],
                'capacidad_rack_u' => $modelo->tipo->es_rack ? (int) $datos['capacidad_rack_u'] : null,
                'custodio_id' => $datos['custodio_id'] ?? null,
                'atributos' => $this->atributos($modelo->tipo, $datos['atributos'] ?? []) ?: (object) [],
                'version_bloqueo' => 0,
                'creado_por' => $autor->id,
            ]);
            $dispositivo->setRelation('modelo', $modelo);
            $this->ubicarEnRack($dispositivo, $datos);
            $dispositivo->save();

            $this->crearInterfaces($dispositivo, $modelo);
            $dispositivo->eventos()->create([
                'tipo_evento' => 'alta',
                'ambiente_destino_id' => $dispositivo->ambiente_id,
                'estado_nuevo' => $dispositivo->estado,
                'custodio_nuevo_id' => $dispositivo->custodio_id,
                'datos' => $dispositivo->rack_id ? ['rack' => $this->montaje($dispositivo)] : null,
                'realizado_por' => $autor->id,
                'ocurrido_en' => now(),
            ]);

            return $dispositivo;
        }));
    }

    /** Rechaza con 409 si otro usuario lo guardó mientras se editaba (RN-34). */
    public function actualizar(Dispositivo $dispositivo, array $datos): Dispositivo
    {
        $this->exigirVigente($dispositivo);
        $propios = $this->propios($datos);

        return $this->sinDuplicados($propios, $dispositivo->fabricante_id, $dispositivo->id, fn () => DB::transaction(function () use ($dispositivo, $datos, $propios) {
            $actual = Dispositivo::lockForUpdate()->findOrFail($dispositivo->id);
            abort_if(
                $actual->version_bloqueo !== (int) $datos['version'],
                409,
                'Otro usuario modificó este dispositivo mientras lo editaba. Cargue la versión actual y repita sus cambios.',
            );

            $actual->fill($propios);
            $atributos = $this->atributos($actual->modelo->tipo, $datos['atributos'] ?? []);
            // Sin importar el orden de las claves: jsonb no lo conserva.
            if ($atributos != $actual->atributos) {
                $actual->atributos = $atributos ?: (object) [];
            }
            if ($actual->modelo->tipo->es_rack) {
                $this->cambiarCapacidad($actual, (int) $datos['capacidad_rack_u']);
            }
            if ($actual->isDirty()) {
                $actual->version_bloqueo++;
                $actual->save();
            }

            return $actual;
        }));
    }

    /**
     * Monta, mueve o desmonta en un rack de su mismo ambiente, con motivo y evento (RF-12, RN-10).
     * Llevarlo a otro ambiente es un cambio de ubicación.
     */
    public function montar(Dispositivo $dispositivo, array $datos, Usuario $autor): Dispositivo
    {
        $this->exigirVigente($dispositivo);

        return DB::transaction(function () use ($dispositivo, $datos, $autor) {
            $actual = Dispositivo::with('modelo.tipo', 'rack')->lockForUpdate()->findOrFail($dispositivo->id);
            $antes = $this->montaje($actual);
            $this->ubicarEnRack($actual, $datos);
            if (! $actual->isDirty()) {
                return $actual;
            }
            $actual->save();
            $actual->eventos()->create([
                'tipo_evento' => 'cambio_ubicacion',
                'ambiente_origen_id' => $actual->ambiente_id,
                'ambiente_destino_id' => $actual->ambiente_id,
                'motivo' => $datos['motivo'],
                'datos' => ['rack_anterior' => $antes, 'rack_nuevo' => $this->montaje($actual->load('rack'))],
                'realizado_por' => $autor->id,
                'ocurrido_en' => now(),
            ]);

            return $actual;
        });
    }

    /** Transceptor y puerto dañado o inhabilitado (RF-11). */
    public function actualizarInterfaz(Dispositivo $dispositivo, Interfaz $interfaz, array $datos): Interfaz
    {
        $this->exigirVigente($dispositivo);
        $transceptor = $datos['transceptor'] ?? null;
        if ($transceptor !== null && ! $interfaz->admiteTransceptor()) {
            $this->rechazar('transceptor', 'Este puerto no lleva transceptor.');
        }
        $mac = array_key_exists('direccion_mac', $datos) ? $datos['direccion_mac'] : $interfaz->direccion_mac;
        $this->validarMacPuerto($dispositivo, $interfaz, $mac);
        $interfaz->update(['transceptor' => $transceptor, 'habilitada' => $datos['habilitada'], 'direccion_mac' => $mac]);

        return $interfaz;
    }

    /** Solo la MAC, sin tocar lo demás del puerto. */
    public function anotarMac(Dispositivo $dispositivo, Interfaz $interfaz, string $mac): void
    {
        $this->exigirVigente($dispositivo);
        $this->validarMacPuerto($dispositivo, $interfaz, $mac);
        $interfaz->update(['direccion_mac' => $mac]);
    }

    /** El puerto admite MAC y no la tienen otro equipo ni otro puerto de este. */
    private function validarMacPuerto(Dispositivo $dispositivo, Interfaz $interfaz, ?string $mac): void
    {
        if ($mac !== null && $mac !== $interfaz->direccion_mac) {
            if (! $interfaz->admiteMac()) {
                $this->rechazar('direccion_mac', 'Este puerto no tiene MAC.');
            }
            if ($otro = Mac::duenio($mac, $dispositivo->id)) {
                $this->rechazar('direccion_mac', "La MAC ya la tiene {$otro->codigo_interno} ({$otro->nombre}).");
            }
            if ($puerto = $dispositivo->interfaces()->whereKeyNot($interfaz->id)->where('direccion_mac', $mac)->value('nombre')) {
                $this->rechazar('direccion_mac', "La MAC ya la tiene el puerto {$puerto}.");
            }
        }
    }

    /** Copia los puertos del modelo. En bloque: la auditoría ya registra el alta del dispositivo. */
    private function crearInterfaces(Dispositivo $dispositivo, ModeloDispositivo $modelo): void
    {
        Interfaz::insert($modelo->puertos->map(fn (PlantillaPuerto $p) => [
            'dispositivo_id' => $dispositivo->id,
            'nombre' => $p->nombre,
            'clase' => 'fisica',
            'medio' => $p->medio,
            'posicion' => $p->posicion,
            'tiene_caras' => $p->tiene_caras,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
    }

    /**
     * Fija rack, posición y unidades, o los vacía si no hay rack. Sin guardar.
     * El rack debe estar en el ambiente del equipo (RN-27) y la posición, libre y dentro de su capacidad (RN-12).
     */
    public function ubicarEnRack(Dispositivo $dispositivo, array $datos): void
    {
        $rackId = $datos['rack_id'] ?? null;
        if ($rackId === null) {
            $dispositivo->forceFill(['rack_id' => null, 'posicion_rack_u' => null, 'unidades_rack' => null]);

            return;
        }
        if ($dispositivo->modelo->tipo->es_rack) {
            $this->rechazar('rack_id', 'Un rack no se monta dentro de otro.');
        }
        $rack = Dispositivo::with('modelo.tipo')->lockForUpdate()->find($rackId);
        if (! $rack?->modelo->tipo->es_rack) {
            $this->rechazar('rack_id', 'Elija un rack o gabinete.');
        }
        if ($rack->estaDadoDeBaja()) {
            $this->rechazar('rack_id', 'El rack está dado de baja.');
        }
        if ($rack->ambiente_id !== $dispositivo->ambiente_id) {
            $this->rechazar('rack_id', 'El rack está en otro ambiente: el equipo toma la ubicación del rack.');
        }

        // La altura del modelo manda; si no la tiene, la indica el técnico o se conserva la que tenía.
        $unidades = $dispositivo->modelo->unidades_rack ?? $datos['unidades_rack'] ?? $dispositivo->unidades_rack;
        if ($unidades === null) {
            $this->rechazar('unidades_rack', 'Indique cuántas U ocupa: su modelo no lo dice.');
        }
        $posicion = (int) $datos['posicion_rack_u'];
        $unidades = (int) $unidades;
        $hasta = $posicion + $unidades - 1;
        if ($hasta > $rack->capacidad_rack_u) {
            $this->rechazar('posicion_rack_u', "No cabe: el rack tiene {$rack->capacidad_rack_u} U y el equipo llegaría a la U{$hasta}.");
        }
        $otro = Dispositivo::query()
            ->where('rack_id', $rack->id)
            ->when($dispositivo->exists, fn ($q) => $q->whereKeyNot($dispositivo->id))
            ->whereRaw('int4range(posicion_rack_u, posicion_rack_u + unidades_rack) && int4range(?, ?)', [$posicion, $hasta + 1])
            ->first();
        if ($otro) {
            $this->rechazar('posicion_rack_u', "Se superpone con {$otro->codigo_interno} ({$otro->nombre}), que ocupa {$otro->posicionesEnRack()}.");
        }

        $dispositivo->forceFill(['rack_id' => $rack->id, 'posicion_rack_u' => $posicion, 'unidades_rack' => $unidades]);
    }

    /** No baja de la U más alta ocupada. La fila del rack ya está bloqueada. */
    private function cambiarCapacidad(Dispositivo $rack, int $capacidad): void
    {
        $ocupada = (int) Dispositivo::where('rack_id', $rack->id)->max(DB::raw('posicion_rack_u + unidades_rack - 1'));
        if ($capacidad < $ocupada) {
            $this->rechazar('capacidad_rack_u', "Hay equipos montados hasta la U{$ocupada}: la capacidad no puede ser menor.");
        }
        $rack->capacidad_rack_u = $capacidad;
    }

    /** Para el historial: dónde estaba montado. */
    public function montaje(Dispositivo $dispositivo): ?array
    {
        return $dispositivo->rack_id === null ? null : [
            'id' => $dispositivo->rack_id,
            'nombre' => $dispositivo->rack?->nombre,
            'posicion' => $dispositivo->posicion_rack_u,
            'unidades' => $dispositivo->unidades_rack,
        ];
    }

    private function propios(array $datos): array
    {
        return array_merge(self::OPCIONALES, Arr::only($datos, ['nombre', ...array_keys(self::OPCIONALES)]));
    }

    /** Valores de los atributos del tipo, sin los vacíos y con su tipo de dato. */
    private function atributos(TipoDispositivo $tipo, array $valores): array
    {
        return $tipo->atributos
            ->filter(fn (DefinicionAtributo $a) => ($valores[$a->clave] ?? null) !== null)
            ->mapWithKeys(fn (DefinicionAtributo $a) => [$a->clave => match ($a->tipo_dato) {
                'entero' => (int) $valores[$a->clave],
                'numero' => (float) $valores[$a->clave],
                'booleano' => (bool) $valores[$a->clave],
                default => (string) $valores[$a->clave],
            }])
            ->all();
    }

    /** Valida antes de guardar y, si otro usuario se adelantó, traduce el rechazo de la base. */
    private function sinDuplicados(array $datos, int $fabricanteId, ?int $id, callable $guardar): Dispositivo
    {
        $this->validarUnicidad($datos, $fabricanteId, $id);
        try {
            return $guardar();
        } catch (UniqueConstraintViolationException $e) {
            $this->validarUnicidad($datos, $fabricanteId, $id);
            throw $e;
        }
    }

    /** Indica qué dispositivo ya tiene el dato (RN-02, RN-41, RN-42). No distingue mayúsculas. */
    private function validarUnicidad(array $datos, int $fabricanteId, ?int $id): void
    {
        $errores = [];
        foreach ([
            'nombre' => 'El nombre',
            'codigo_patrimonial' => 'El código patrimonial',
            'numero_serie' => 'El número de serie',
            'direccion_mac' => 'La MAC',
        ] as $campo => $etiqueta) {
            if ($datos[$campo] === null) {
                continue;
            }
            $otro = $campo === 'direccion_mac' ? Mac::duenio($datos[$campo], $id) : Dispositivo::query()
                ->whereRaw("lower({$campo}::text) = lower(?)", [$datos[$campo]])
                ->when($campo === 'numero_serie', fn ($q) => $q->where('fabricante_id', $fabricanteId))
                ->when($id, fn ($q) => $q->whereKeyNot($id))
                ->first(['codigo_interno', 'nombre']);
            if ($otro) {
                $errores[$campo] = "{$etiqueta} ya lo tiene {$otro->codigo_interno} ({$otro->nombre}).";
            }
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    public function exigirVigente(Dispositivo $dispositivo): void
    {
        if ($dispositivo->estaDadoDeBaja()) {
            $this->rechazar('dispositivo', 'El dispositivo está dado de baja y no se modifica.');
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
