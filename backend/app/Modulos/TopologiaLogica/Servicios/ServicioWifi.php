<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsociacionInalambrica;
use App\Modulos\TopologiaLogica\Modelos\RedInalambrica;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Wi-Fi: un router o AP emite redes (SSID, seguridad, clave, banda, canal) y los equipos con interfaz
 * inalámbrica se conectan a una red de su mismo piso dando la clave.
 */
class ServicioWifi
{
    /** Tipos que emiten Wi-Fi (por su ícono del catálogo). */
    public const EMISORES = ['access_point', 'router'];

    public function esEmisor(Dispositivo $dispositivo): bool
    {
        return in_array($dispositivo->modelo->tipo->icono, self::EMISORES, true);
    }

    /** Primera interfaz inalámbrica física habilitada; sin ella el equipo no se conecta por Wi-Fi. */
    public function interfazInalambrica(Dispositivo $dispositivo): ?Interfaz
    {
        return $dispositivo->interfaces()->where('clase', 'fisica')->where('medio', 'inalambrico')
            ->where('habilitada', true)->orderBy('posicion')->orderBy('id')->first();
    }

    /**
     * Lo que el panel Wi-Fi del equipo necesita: sus redes si emite; su conexión y las redes a su alcance si es cliente.
     *
     * @return array<string, mixed>
     */
    public function estado(Dispositivo $dispositivo): array
    {
        $dispositivo->loadMissing('modelo.tipo', 'ambiente');
        $emisor = $this->esEmisor($dispositivo);
        $cliente = ! $emisor && $this->interfazInalambrica($dispositivo) !== null;
        $asociacion = $cliente ? AsociacionInalambrica::with('red.emisor', 'interfaz')->firstWhere('dispositivo_id', $dispositivo->id) : null;

        return [
            'emisor' => $emisor,
            'cliente' => $cliente,
            'redes' => $emisor
                ? RedInalambrica::where('dispositivo_id', $dispositivo->id)->withCount('asociaciones')->with('vlan', 'emisor')->orderBy('ssid')->get()
                    ->map(fn (RedInalambrica $r) => $this->red($r))->all()
                : [],
            'conexion' => $asociacion ? [
                'red' => $this->red($asociacion->red),
                'interfaz' => $asociacion->interfaz->nombre,
                'en_alcance' => $this->enAlcance($dispositivo, $asociacion->red->emisor),
                'desde' => $asociacion->created_at?->toIso8601String(),
            ] : null,
            'disponibles' => $cliente ? $this->disponibles($dispositivo)->map(fn (RedInalambrica $r) => $this->red($r))->values()->all() : [],
        ];
    }

    public function crearRed(Dispositivo $emisor, array $datos): RedInalambrica
    {
        $emisor->loadMissing('modelo.tipo');
        if (! $this->esEmisor($emisor)) {
            throw ValidationException::withMessages(['ssid' => 'Solo un router o un access point emite Wi-Fi.']);
        }
        $this->validarClave($datos, null);
        $this->ssidLibre($emisor, $datos['ssid'], null);

        $red = new RedInalambrica($this->campos($datos, null));
        $red->dispositivo_id = $emisor->id;
        $red->save();

        return $red;
    }

    /** Cambiar la seguridad o la clave desconecta a los clientes: deben volver a conectarse con la nueva. */
    public function actualizarRed(RedInalambrica $red, array $datos): RedInalambrica
    {
        $this->validarClave($datos, $red);
        $this->ssidLibre($red->emisor, $datos['ssid'], $red->id);

        return DB::transaction(function () use ($red, $datos) {
            $campos = $this->campos($datos, $red);
            $cambiaAcceso = $campos['seguridad'] !== $red->seguridad || (array_key_exists('clave', $campos) && $campos['clave'] !== $red->clave);
            $red->update($campos);
            if ($cambiaAcceso || ! $red->activa) {
                $red->asociaciones()->get()->each->delete();
            }

            return $red;
        });
    }

    public function conectar(Dispositivo $cliente, RedInalambrica $red, ?string $clave, Usuario $autor): AsociacionInalambrica
    {
        $cliente->loadMissing('modelo.tipo', 'ambiente');
        $red->loadMissing('emisor.ambiente', 'emisor.modelo.tipo');
        $interfaz = $this->esEmisor($cliente) ? null : $this->interfazInalambrica($cliente);
        $motivo = match (true) {
            $interfaz === null => "{$cliente->nombre} no tiene una interfaz inalámbrica habilitada.",
            ! $red->activa => "La red {$red->ssid} está desactivada.",
            $red->emisor->estaDadoDeBaja() || $red->emisor->ambiente_id === null => "{$red->emisor->nombre} no está instalado.",
            ! $this->enAlcance($cliente, $red->emisor) => "{$red->ssid} no llega hasta aquí: el equipo y {$red->emisor->nombre} deben estar en el mismo piso.",
            $red->seguridad !== 'abierta' && ! hash_equals((string) $red->clave, (string) $clave) => 'Clave incorrecta.',
            default => null,
        };
        if ($motivo) {
            throw ValidationException::withMessages([$motivo === 'Clave incorrecta.' ? 'clave' : 'red_id' => $motivo]);
        }

        return DB::transaction(function () use ($cliente, $red, $interfaz, $autor) {
            // Una sola red a la vez: conectarse a otra reemplaza la anterior.
            AsociacionInalambrica::where('dispositivo_id', $cliente->id)->get()->each->delete();

            return AsociacionInalambrica::create([
                'dispositivo_id' => $cliente->id,
                'red_inalambrica_id' => $red->id,
                'interfaz_id' => $interfaz->id,
                'conectado_por' => $autor->id,
            ]);
        });
    }

    public function desconectar(Dispositivo $cliente): void
    {
        AsociacionInalambrica::where('dispositivo_id', $cliente->id)->get()->each->delete();
    }

    /**
     * Conexiones Wi-Fi vigentes entre los equipos dados (las dos puntas en la lista y en el mismo piso), para los diagramas.
     *
     * @param  Collection<int, int>  $ids
     * @return list<array{id: int, ap_id: int, cliente_id: int, ssid: string, interfaz: string}>
     */
    public function enlacesEntre(Collection $ids): array
    {
        return $this->asociacionesDe($ids)
            ->filter(fn (AsociacionInalambrica $a) => $ids->contains($a->red->dispositivo_id))
            ->map(fn (AsociacionInalambrica $a) => $this->enlace($a))->values()->all();
    }

    /**
     * Conexiones Wi-Fi vigentes en las que participa alguno de los equipos dados (la otra punta puede no estar).
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, AsociacionInalambrica>
     */
    public function asociacionesDe(Collection $ids): Collection
    {
        return AsociacionInalambrica::with('red.emisor.ambiente', 'cliente.ambiente', 'interfaz')
            ->whereHas('red', fn ($q) => $q->where('activa', true))
            ->where(fn ($q) => $q->whereIn('dispositivo_id', $ids)->orWhereHas('red', fn ($r) => $r->whereIn('dispositivo_id', $ids)))
            ->get()
            ->filter(fn (AsociacionInalambrica $a) => ! $a->cliente->estaDadoDeBaja() && ! $a->red->emisor->estaDadoDeBaja()
                && $this->enAlcance($a->cliente, $a->red->emisor))
            ->values();
    }

    /** @return array{id: int, ap_id: int, cliente_id: int, ssid: string, interfaz: string} */
    public function enlace(AsociacionInalambrica $a): array
    {
        return [
            'id' => $a->id,
            'ap_id' => $a->red->dispositivo_id,
            'cliente_id' => $a->dispositivo_id,
            'ssid' => $a->red->ssid,
            'interfaz' => $a->interfaz->nombre,
        ];
    }

    /** El Wi-Fi alcanza a los equipos de su mismo piso. */
    private function enAlcance(Dispositivo $cliente, Dispositivo $emisor): bool
    {
        return $cliente->ambiente !== null && $emisor->ambiente !== null && $cliente->ambiente->piso_id === $emisor->ambiente->piso_id;
    }

    /** @return Collection<int, RedInalambrica> */
    private function disponibles(Dispositivo $cliente): Collection
    {
        if ($cliente->ambiente === null) {
            return collect();
        }

        return RedInalambrica::where('activa', true)->with('vlan')->withCount('asociaciones')
            ->whereHas('emisor', fn ($q) => $q->vigentes()->whereHas('ambiente', fn ($a) => $a->where('piso_id', $cliente->ambiente->piso_id)))
            ->with('emisor')->orderBy('ssid')->get();
    }

    private function validarClave(array $datos, ?RedInalambrica $red): void
    {
        $protegida = $datos['seguridad'] !== 'abierta';
        $nueva = $datos['clave'] ?? null;
        // Al editar, la clave vacía conserva la guardada (si la red ya era protegida).
        if ($protegida && ($nueva === null || $nueva === '') && ($red === null || $red->clave === null)) {
            throw ValidationException::withMessages(['clave' => 'Una red protegida necesita clave.']);
        }
    }

    private function ssidLibre(Dispositivo $emisor, string $ssid, ?int $excepto): void
    {
        $existe = RedInalambrica::where('dispositivo_id', $emisor->id)->where('ssid', $ssid)
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto))->exists();
        if ($existe) {
            throw ValidationException::withMessages(['ssid' => "{$emisor->nombre} ya emite la red {$ssid}."]);
        }
    }

    /** @return array<string, mixed> */
    private function campos(array $datos, ?RedInalambrica $red): array
    {
        $campos = [
            'ssid' => $datos['ssid'],
            'seguridad' => $datos['seguridad'],
            'banda' => $datos['banda'],
            'canal' => $datos['canal'] ?? null,
            'vlan_id' => $datos['vlan_id'] ?? null,
            'activa' => $datos['activa'] ?? true,
        ];
        if ($datos['seguridad'] === 'abierta') {
            $campos['clave'] = null;
        } elseif (($datos['clave'] ?? '') !== '') {
            $campos['clave'] = $datos['clave'];
        } elseif ($red === null) {
            $campos['clave'] = null;
        }

        return $campos;
    }

    /** @return array<string, mixed> */
    private function red(RedInalambrica $r): array
    {
        return [
            'id' => $r->id,
            'emisor' => ['id' => $r->dispositivo_id, 'nombre' => $r->emisor->nombre],
            'ssid' => $r->ssid,
            'seguridad' => $r->seguridad,
            'tiene_clave' => $r->clave !== null,
            'banda' => $r->banda,
            'canal' => $r->canal,
            'vlan' => $r->vlan ? ['id' => $r->vlan->id, 'numero' => $r->vlan->numero, 'nombre' => $r->vlan->nombre] : null,
            'activa' => $r->activa,
            'clientes' => $r->asociaciones_count ?? $r->asociaciones()->count(),
        ];
    }
}
