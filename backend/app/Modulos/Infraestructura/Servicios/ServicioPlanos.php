<?php

namespace App\Modulos\Infraestructura\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Plano esquemático de un piso (RF-07, RF-34, RN-24): un contenedor por ambiente,
 * en grilla mientras no se acomode, con imagen de fondo y dibujo (muros, puertas, ventanas y escaleras) opcionales.
 * El área común no es un contenedor: es el lienzo del piso.
 * Cada dispositivo se dibuja solo en el plano de su piso, dentro de su ambiente o suelto
 * si está en el área común (RF-35, RN-25); los montados en un rack van con el rack.
 */
class ServicioPlanos
{
    public const ANCHO = 260;

    public const ALTO = 180;

    public const SEPARACION = 40;

    public const COLUMNAS = 4;

    /** Capas activables del plano (análisis 10.4). */
    public const CAPAS = ['red' => 'Red', 'equipos' => 'Equipos informáticos', 'puntos' => 'Elementos pasivos', 'racks' => 'Racks'];

    public function plano(Piso $piso, Usuario $usuario): array
    {
        $piso->loadMissing('edificio.sede');
        $ambientes = $this->ambientes($piso);
        $this->completarGrilla($ambientes);
        $areaComun = $piso->ambientes()->where('es_area_comun', true)->value('id');
        $dispositivos = $this->dispositivos($piso);
        $conteo = Dispositivo::query()
            ->whereIn('ambiente_id', $ambientes->pluck('id'))
            ->where('estado', '!=', Dispositivo::DADO_DE_BAJA)
            ->selectRaw('ambiente_id, count(*) as total')->groupBy('ambiente_id')->pluck('total', 'ambiente_id');

        return [
            'piso' => [
                'id' => $piso->id,
                'nombre' => $piso->nombre,
                'nivel' => $piso->nivel,
                'edificio' => ['id' => $piso->edificio->id, 'nombre' => $piso->edificio->nombre],
                'sede' => ['id' => $piso->edificio->sede->id, 'nombre' => $piso->edificio->sede->nombre],
            ],
            'version' => $piso->plano_version,
            'tiene_fondo' => $piso->plano_fondo_ruta !== null,
            // Dónde va la imagen, debajo de todo; sin ancho guardado se usa su tamaño natural.
            'fondo' => $piso->plano_fondo_ruta === null ? null : [
                'x' => (int) $piso->plano_fondo_x,
                'y' => (int) $piso->plano_fondo_y,
                'ancho' => $piso->plano_fondo_ancho,
            ],
            'dibujo' => $piso->plano_dibujo,
            'dibujo_version' => (int) $piso->plano_dibujo_version,
            'area_comun_id' => $areaComun,
            'ambientes' => $ambientes->map(fn (Ambiente $a) => [
                'id' => $a->id,
                'nombre' => $a->nombre,
                'codigo' => $a->codigo,
                'tipo' => $a->tipo->nombre,
                'x' => (int) $a->plano_x,
                'y' => (int) $a->plano_y,
                'ancho' => (int) $a->plano_ancho,
                'alto' => (int) $a->plano_alto,
                'dispositivos_count' => (int) ($conteo[$a->id] ?? 0),
            ])->values()->all(),
            'dispositivos' => $dispositivos->map(fn (Dispositivo $d) => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'codigo_interno' => $d->codigo_interno,
                'estado' => $d->estado,
                'ambiente_id' => $d->ambiente_id,
                'en_area_comun' => $d->ambiente_id === $areaComun,
                'x' => $d->plano_x,
                'y' => $d->plano_y,
                'tipo' => ['nombre' => $d->modelo->tipo->nombre, 'icono' => $d->modelo->tipo->icono],
                'capa' => $this->capa($d),
                'montados_count' => $d->modelo->tipo->es_rack ? (int) $d->montados_count : null,
            ])->values()->all(),
            'capas' => self::CAPAS,
            'puede_editar' => $usuario->can('editarPlano', $piso),
        ];
    }

    /**
     * Guarda posición y tamaño de los contenedores y la posición de los dispositivos dentro de su
     * ambiente; moverlo dentro de su ambiente no es un cambio de ubicación (RN-26).
     * Rechaza con 409 si otro usuario guardó antes (RN-34).
     *
     * @param  list<array{id: int, x: int, y: int, ancho: int, alto: int}>  $contenedores
     * @param  list<array{id: int, x: int, y: int}>  $posiciones
     * @param  array{x: int, y: int, ancho: int}|null  $fondo  posición y ancho de la imagen de fondo
     */
    public function guardar(Piso $piso, array $contenedores, array $posiciones, int $version, ?array $fondo = null): void
    {
        DB::transaction(function () use ($piso, $contenedores, $posiciones, $version, $fondo) {
            $actual = $this->bloquear($piso, $version);
            if ($fondo !== null && $actual->plano_fondo_ruta !== null) {
                $actual->forceFill(['plano_fondo_x' => $fondo['x'], 'plano_fondo_y' => $fondo['y'], 'plano_fondo_ancho' => $fondo['ancho']]);
            }
            $this->acomodar($actual, $contenedores, $posiciones);
            $this->nuevaVersion($actual);
        });
    }

    private function acomodar(Piso $piso, array $contenedores, array $posiciones): void
    {
        $ambientes = $this->ambientes($piso)->keyBy('id');
        foreach ($contenedores as $c) {
            $ambiente = $ambientes->get($c['id']) ?? $this->rechazar('ambientes', 'Uno de los ambientes no pertenece a este piso.');
            $this->ubicar($ambiente, $c['x'], $c['y'], $c['ancho'], $c['alto']);
        }
        $dispositivos = $this->dispositivos($piso)->keyBy('id');
        foreach ($posiciones as $p) {
            $dispositivo = $dispositivos->get($p['id']) ?? $this->rechazar('dispositivos', 'Uno de los dispositivos no está en este piso o está montado en un rack.');
            $dispositivo->forceFill(['plano_x' => $p['x'], 'plano_y' => $p['y']]);
            if ($dispositivo->isDirty()) {
                $dispositivo->save();
            }
        }
    }

    /**
     * Reemplaza el dibujo del piso (null lo quita) y, si se generó, acomoda sus ambientes y equipos.
     * Rechaza con 409 si otro usuario lo dibujó antes.
     */
    public function guardarDibujo(Piso $piso, ?array $dibujo, int $version, array $contenedores = [], array $posiciones = []): void
    {
        DB::transaction(function () use ($piso, $dibujo, $version, $contenedores, $posiciones) {
            $actual = Piso::lockForUpdate()->findOrFail($piso->id);
            abort_if($actual->plano_dibujo_version !== $version, 409, 'Otro usuario guardó el dibujo de este piso mientras usted dibujaba.');
            $actual->forceFill(['plano_dibujo' => $dibujo, 'plano_dibujo_version' => $version + 1])->save();
            if ($contenedores || $posiciones) {
                $this->acomodar($actual, $contenedores, $posiciones);
                $this->nuevaVersion($actual);
            }
        });
    }

    /** PNG o JPG (el PDF se convierte en imagen en el navegador). Reemplaza el anterior. */
    public function subirFondo(Piso $piso, UploadedFile $archivo): void
    {
        $ruta = $archivo->storeAs('planos', "piso-{$piso->id}-".Str::uuid().'.'.$archivo->extension(), 'local');
        $anterior = $piso->plano_fondo_ruta;
        DB::transaction(function () use ($piso, $ruta) {
            $actual = Piso::lockForUpdate()->findOrFail($piso->id);
            $actual->forceFill(['plano_fondo_ruta' => $ruta]);
            // Si reemplaza otra imagen, conserva el ajuste; si es la primera, empieza en la esquina de los ambientes.
            if ($actual->getOriginal('plano_fondo_ruta') === null) {
                $ambientes = $actual->ambientes()->whereNotNull('plano_x');
                $actual->forceFill([
                    'plano_fondo_x' => (int) ($ambientes->clone()->min('plano_x') ?? 0),
                    'plano_fondo_y' => (int) ($ambientes->clone()->min('plano_y') ?? 0),
                    'plano_fondo_ancho' => null,
                ]);
            }
            $this->nuevaVersion($actual);
        });
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }
    }

    public function quitarFondo(Piso $piso): void
    {
        $anterior = $piso->plano_fondo_ruta;
        $piso->forceFill(['plano_fondo_ruta' => null]);
        $this->nuevaVersion($piso);
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }
    }

    /**
     * Aplica posición y tamaño de los ambientes del otro piso con el mismo nombre (RF-07).
     * Solo mueve contenedores: no copia ni mueve dispositivos.
     *
     * @return int ambientes acomodados
     */
    public function copiar(Piso $destino, Piso $origen): int
    {
        if ($destino->is($origen)) {
            $this->rechazar('piso_id', 'Elija otro piso.');
        }

        return DB::transaction(function () use ($destino, $origen) {
            $actual = Piso::lockForUpdate()->findOrFail($destino->id);
            $modelos = $this->ambientes($origen)->whereNotNull('plano_x')->keyBy(fn ($a) => mb_strtolower(trim($a->nombre)));
            $copiados = 0;
            foreach ($this->ambientes($actual) as $ambiente) {
                $modelo = $modelos->get(mb_strtolower(trim($ambiente->nombre)));
                if ($modelo) {
                    $this->ubicar($ambiente, $modelo->plano_x, $modelo->plano_y, $modelo->plano_ancho, $modelo->plano_alto);
                    $copiados++;
                }
            }
            if ($copiados === 0) {
                $this->rechazar('piso_id', 'El otro piso no tiene ambientes acomodados con los mismos nombres.');
            }
            $this->nuevaVersion($actual);

            return $copiados;
        });
    }

    /** Vigentes, en ambientes vigentes del piso (incluida el área común) y sin montar en un rack. */
    private function dispositivos(Piso $piso): Collection
    {
        return Dispositivo::query()
            ->whereIn('ambiente_id', $piso->ambientes()->whereNull('dado_de_baja_en')->select('id'))
            ->where('estado', '!=', Dispositivo::DADO_DE_BAJA)
            ->whereNull('rack_id')
            ->with('modelo.tipo.categoria')
            ->withCount('montados')
            ->orderBy('nombre')
            ->get();
    }

    private function capa(Dispositivo $d): string
    {
        $tipo = $d->modelo->tipo;

        return match (true) {
            $tipo->es_rack => 'racks',
            $tipo->es_pasivo => 'puntos',
            $tipo->categoria->nombre === 'Redes y comunicaciones' => 'red',
            default => 'equipos',
        };
    }

    /** Ambientes vigentes del piso, sin el área común (RN-24). */
    private function ambientes(Piso $piso): Collection
    {
        return $piso->hijos()->whereNull('dado_de_baja_en')->with('tipo')->orderBy('nombre')->get();
    }

    /** Los que nunca se acomodaron ocupan la primera celda libre de la grilla (no se guarda hasta que se edite). */
    private function completarGrilla(Collection $ambientes): void
    {
        $ocupados = $ambientes->whereNotNull('plano_x')
            ->map(fn ($a) => [$a->plano_x, $a->plano_y, $a->plano_ancho, $a->plano_alto])->values()->all();
        $celda = 0;
        foreach ($ambientes->whereNull('plano_x') as $ambiente) {
            do {
                $x = self::SEPARACION + ($celda % self::COLUMNAS) * (self::ANCHO + self::SEPARACION);
                $y = self::SEPARACION + intdiv($celda, self::COLUMNAS) * (self::ALTO + self::SEPARACION);
                $celda++;
            } while ($this->choca([$x, $y, self::ANCHO, self::ALTO], $ocupados));
            $ocupados[] = [$x, $y, self::ANCHO, self::ALTO];
            $ambiente->forceFill(['plano_x' => $x, 'plano_y' => $y, 'plano_ancho' => self::ANCHO, 'plano_alto' => self::ALTO]);
        }
    }

    private function choca(array $r, array $ocupados): bool
    {
        foreach ($ocupados as $o) {
            if ($r[0] < $o[0] + $o[2] && $o[0] < $r[0] + $r[2] && $r[1] < $o[1] + $o[3] && $o[1] < $r[1] + $r[3]) {
                return true;
            }
        }

        return false;
    }

    private function ubicar(Ambiente $ambiente, int $x, int $y, int $ancho, int $alto): void
    {
        $ambiente->forceFill(['plano_x' => $x, 'plano_y' => $y, 'plano_ancho' => $ancho, 'plano_alto' => $alto]);
        if ($ambiente->isDirty()) {
            $ambiente->save();
        }
    }

    private function bloquear(Piso $piso, int $version): Piso
    {
        $actual = Piso::lockForUpdate()->findOrFail($piso->id);
        abort_if(
            $actual->plano_version !== $version,
            409,
            'Otro usuario guardó este plano mientras lo editaba. Se cargó la versión actual: repita sus cambios.',
        );

        return $actual;
    }

    private function nuevaVersion(Piso $piso): void
    {
        $piso->plano_version++;
        $piso->save();
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
