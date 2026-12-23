<?php

namespace App\Modulos\Infraestructura\Servicios;

use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Copiar, trasladar o intercambiar un piso entero (por ejemplo, la mudanza de una unidad del 2.º al 1.er piso).
 *
 * Copiar lleva solo la distribución: plano (imagen de fondo y dibujo) y ambientes con su forma; los equipos no se duplican.
 * Trasladar lleva todo: los ambientes cambian de piso y con ellos sus equipos, racks y cables,
 * que conservan su posición; cada equipo registra su cambio de ubicación con el motivo.
 * Intercambiar hace lo mismo en ambos sentidos cuando el destino está ocupado.
 */
class ServicioTrasladoPiso
{
    public function __construct(
        private ServicioInfraestructura $infraestructura,
        private ServicioNomenclatura $nomenclatura,
    ) {}

    /**
     * Lo que se llevaría: para la vista previa del asistente.
     *
     * @return array{ambientes: int, dispositivos: int, racks: int, cables: int, cables_externos: int, tiene_fondo: bool, tiene_dibujo: bool}
     */
    public function resumen(Piso $piso): array
    {
        $dispositivos = $this->dispositivos($piso);
        [$internos, $externos] = $this->cables($dispositivos->pluck('id')->all());

        return [
            'ambientes' => $piso->hijos()->whereNull('dado_de_baja_en')->count(),
            'dispositivos' => $dispositivos->count(),
            'racks' => $dispositivos->filter(fn (Dispositivo $d) => $d->modelo->tipo->es_rack)->count(),
            'cables' => $internos,
            'cables_externos' => $externos,
            'tiene_fondo' => $piso->plano_fondo_ruta !== null,
            'tiene_dibujo' => $piso->plano_dibujo !== null,
        ];
    }

    /**
     * Crea en el destino los mismos ambientes (nombre, código, tipo, unidad y forma) y copia la imagen de fondo y el dibujo.
     *
     * @param  array{destino_piso_id?: int|null, nuevo_piso?: array{edificio_id: int, nombre: string, nivel: int}|null}  $datos
     */
    public function copiar(Piso $origen, array $datos): Piso
    {
        $copia = null;
        $anterior = null;
        $destino = DB::transaction(function () use ($origen, $datos, &$copia, &$anterior) {
            $destino = $this->destino($origen, $datos);
            foreach ($this->ambientes($origen) as $ambiente) {
                $nuevo = $destino->ambientes()->make($ambiente->only(['nombre', 'codigo', 'tipo_ambiente_id', 'unidad_organizacional_id']));
                $nuevo->forceFill($ambiente->only(['plano_x', 'plano_y', 'plano_ancho', 'plano_alto']))->save();
            }
            if ($origen->plano_fondo_ruta && Storage::disk('local')->exists($origen->plano_fondo_ruta)) {
                $copia = 'planos/piso-'.$destino->id.'-'.Str::uuid().'.'.pathinfo($origen->plano_fondo_ruta, PATHINFO_EXTENSION);
                Storage::disk('local')->copy($origen->plano_fondo_ruta, $copia);
                $anterior = $destino->plano_fondo_ruta;
                $destino->forceFill($this->fondo($origen, $copia));
            }
            if ($origen->plano_dibujo) {
                $this->dibujar($destino, $origen->plano_dibujo);
            }
            $destino->plano_version++;
            $destino->save();

            return $destino;
        });
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        return $destino;
    }

    /**
     * Mueve los ambientes vigentes del origen al destino vacío con todo lo que contienen.
     * El área común no se mueve: sus equipos pasan al área común del destino.
     *
     * @param  array{destino_piso_id?: int|null, nuevo_piso?: array{edificio_id: int, nombre: string, nivel: int}|null, motivo: string, renombrar?: bool, dar_de_baja_origen?: bool}  $datos
     * @return array{piso: Piso, ambientes: int, dispositivos: int, renombrados: int}
     */
    public function trasladar(Piso $origen, array $datos, Usuario $autor): array
    {
        $anterior = null;
        $resultado = DB::transaction(function () use ($origen, $datos, $autor, &$anterior) {
            $origen = Piso::with('edificio.sede')->lockForUpdate()->findOrFail($origen->id);
            $destino = $this->destino($origen, $datos);
            $destino->load('edificio.sede');

            // Si el otro edificio ya tiene su ambiente técnico principal, el que llega deja de serlo.
            if ($destino->edificio_id !== $origen->edificio_id && Ambiente::where('es_tecnico_principal', true)
                ->whereHas('piso', fn ($q) => $q->where('edificio_id', $destino->edificio_id))->exists()) {
                $this->ambientes($origen)->where('es_tecnico_principal', true)
                    ->each(fn (Ambiente $a) => $a->forceFill(['es_tecnico_principal' => false])->save());
            }
            $conteo = $this->mudar([[$origen, $destino]], $datos, $autor);

            if ($origen->plano_fondo_ruta) {
                $anterior = $destino->plano_fondo_ruta;
                $destino->forceFill($this->fondo($origen, $origen->plano_fondo_ruta));
                $origen->forceFill(['plano_fondo_ruta' => null, 'plano_fondo_x' => 0, 'plano_fondo_y' => 0, 'plano_fondo_ancho' => null]);
            }
            if ($origen->plano_dibujo) {
                $this->dibujar($destino, $origen->plano_dibujo);
                $this->dibujar($origen, null);
            }
            $this->nuevaVersion($origen, $destino);

            if ($datos['dar_de_baja_origen'] ?? false) {
                $this->infraestructura->darDeBaja($origen);
            }

            return ['piso' => $destino, ...$conteo];
        });
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        return $resultado;
    }

    /**
     * Intercambia el contenido de dos pisos: cada uno se lleva al otro sus ambientes, equipos, racks,
     * cables, forma de los cables, imagen de fondo y dibujo. Nada se mezcla.
     *
     * @param  array{destino_piso_id: int, motivo: string, renombrar?: bool}  $datos
     * @return array{piso: Piso, ambientes: int, dispositivos: int, renombrados: int}
     */
    public function intercambiar(Piso $origen, array $datos, Usuario $autor): array
    {
        return DB::transaction(function () use ($origen, $datos, $autor) {
            $origen = Piso::with('edificio.sede')->lockForUpdate()->findOrFail($origen->id);
            $destino = Piso::with('edificio.sede')->lockForUpdate()->findOrFail($datos['destino_piso_id']);
            if ($destino->is($origen)) {
                $this->rechazar('destino_piso_id', 'Elija otro piso.');
            }
            if ($destino->estaDadoDeBaja()) {
                $this->rechazar('destino_piso_id', 'El piso destino está dado de baja.');
            }
            $this->sinRepetidos($origen, $destino);
            $this->sinRepetidos($destino, $origen);

            $conteo = $this->mudar([[$origen, $destino], [$destino, $origen]], $datos, $autor);

            $fondoOrigen = $this->fondo($origen, $origen->plano_fondo_ruta);
            $origen->forceFill($this->fondo($destino, $destino->plano_fondo_ruta));
            $destino->forceFill($fondoOrigen);
            if ($origen->plano_dibujo || $destino->plano_dibujo) {
                $dibujoOrigen = $origen->plano_dibujo;
                $this->dibujar($origen, $destino->plano_dibujo);
                $this->dibujar($destino, $dibujoOrigen);
            }
            $this->nuevaVersion($origen, $destino);

            return ['piso' => $destino, ...$conteo];
        });
    }

    /**
     * Lleva lo de cada origen a su destino; todo se lee antes de mover para que en un intercambio no se mezcle.
     * Los nombres repetidos entre ambos pisos se cambian por unos temporales mientras dura la mudanza.
     *
     * @param  list<array{0: Piso, 1: Piso}>  $pares
     * @return array{ambientes: int, dispositivos: int, renombrados: int}
     */
    private function mudar(array $pares, array $datos, Usuario $autor): array
    {
        $planes = array_map(function (array $par) {
            [$origen, $destino] = $par;
            $dispositivos = $this->dispositivos($origen);

            return [
                'origen' => $origen,
                'destino' => $destino,
                'ambientes' => $this->ambientes($origen),
                'dispositivos' => $dispositivos,
                'area_origen' => $origen->ambientes()->where('es_area_comun', true)->value('id'),
                'area_destino' => $destino->ambientes()->where('es_area_comun', true)->sole()->setRelation('piso', $destino),
                // Nombre del lugar anterior, para reconocer los nombres que siguen la convención.
                'antes' => $dispositivos->mapWithKeys(fn (Dispositivo $d) => [$d->id => $this->conPiso($d->ambiente, $origen)]),
            ];
        }, $pares);

        $moviendo = collect($planes)->flatMap(fn ($p) => $p['ambientes']);
        DB::table('ambientes')->whereIn('id', $moviendo->pluck('id'))->update(['nombre' => DB::raw("'~' || id")]);
        foreach ($planes as $plan) {
            foreach ($plan['ambientes'] as $ambiente) {
                $ambiente->piso_id = $plan['destino']->id;
                $ambiente->save();
            }
        }
        foreach ($moviendo as $ambiente) {
            DB::table('ambientes')->where('id', $ambiente->id)->update(['nombre' => $ambiente->nombre]);
        }

        // Nombres nuevos: primero todos se liberan, luego se asignan; si otro equipo usa el nombre, el siguiente libre.
        $nombres = [];
        foreach ($planes as $i => $plan) {
            foreach ($plan['dispositivos'] as $d) {
                $ahora = $d->ambiente_id === $plan['area_origen'] ? $plan['area_destino'] : $this->conPiso($d->ambiente, $plan['destino']);
                $nuevo = ($datos['renombrar'] ?? false) ? $this->nomenclatura->equivalente($d->nombre, $this->nomenclatura->objetivoDe($d->modelo->tipo), $plan['antes'][$d->id], $ahora, $d->modelo->tipo) : null;
                if ($nuevo !== null) {
                    $nombres[$d->id] = [$nuevo, $ahora];
                }
            }
        }
        DB::table('dispositivos')->whereIn('id', array_keys($nombres))->update(['nombre' => DB::raw("'~' || id")]);

        foreach ($planes as $plan) {
            foreach ($plan['dispositivos'] as $dispositivo) {
                $desde = $dispositivo->ambiente_id;
                if ($desde === $plan['area_origen']) {
                    $dispositivo->ambiente_id = $plan['area_destino']->id;
                }
                $extra = ['piso_anterior' => $plan['origen']->nombre, 'piso_nuevo' => $plan['destino']->nombre];
                if (isset($nombres[$dispositivo->id])) {
                    [$nuevo, $ahora] = $nombres[$dispositivo->id];
                    if (Dispositivo::where('nombre', $nuevo)->exists()) {
                        $tipo = $dispositivo->modelo->tipo;
                        $nuevo = $this->nomenclatura->proponer($this->nomenclatura->objetivoDe($tipo), $ahora, $tipo);
                    }
                    $extra['nombre_anterior'] = $dispositivo->nombre;
                    $dispositivo->nombre = $nuevo;
                }
                if ($dispositivo->isDirty()) {
                    $dispositivo->save();
                }
                $dispositivo->eventos()->create([
                    'tipo_evento' => 'cambio_ubicacion',
                    'ambiente_origen_id' => $desde,
                    'ambiente_destino_id' => $dispositivo->ambiente_id,
                    'motivo' => $datos['motivo'],
                    'datos' => $extra,
                    'realizado_por' => $autor->id,
                    'ocurrido_en' => now(),
                ]);
            }
        }

        // La forma de los cables va con cada piso; la que quedaba en un destino vacío ya no sirve.
        foreach ($planes as $plan) {
            DB::table('trazos_cables')->where('vista', "piso:{$plan['origen']->id}")->update(['vista' => "mudanza:{$plan['destino']->id}", 'updated_at' => now()]);
        }
        foreach ($planes as $plan) {
            DB::table('trazos_cables')->where('vista', "piso:{$plan['destino']->id}")->delete();
            DB::table('trazos_cables')->where('vista', "mudanza:{$plan['destino']->id}")->update(['vista' => "piso:{$plan['destino']->id}"]);
        }

        return [
            'ambientes' => $moviendo->count(),
            'dispositivos' => collect($planes)->sum(fn ($p) => $p['dispositivos']->count()),
            'renombrados' => count($nombres),
        ];
    }

    private function nuevaVersion(Piso ...$pisos): void
    {
        foreach ($pisos as $piso) {
            $piso->plano_version++;
            $piso->save();
        }
    }

    /** Los ambientes que llegan no pueden llamarse como uno dado de baja que queda en el destino. */
    private function sinRepetidos(Piso $origen, Piso $destino): void
    {
        $repetidos = $destino->hijos()->whereNotNull('dado_de_baja_en')->whereIn('nombre', $this->ambientes($origen)->pluck('nombre'))->pluck('nombre');
        if ($repetidos->isNotEmpty()) {
            $this->rechazar('destino_piso_id', "«{$destino->nombre}» tiene ambientes dados de baja con el mismo nombre: ".$repetidos->join(', ').'.');
        }
    }

    /** Un piso existente o uno nuevo; debe quedar vacío: sin ambientes vigentes ni equipos en su área común. */
    private function destino(Piso $origen, array $datos): Piso
    {
        if (! empty($datos['nuevo_piso'])) {
            $nuevo = $datos['nuevo_piso'];

            return $this->infraestructura->crearPiso(Edificio::findOrFail($nuevo['edificio_id']), ['nombre' => $nuevo['nombre'], 'nivel' => $nuevo['nivel']]);
        }

        $destino = Piso::lockForUpdate()->findOrFail($datos['destino_piso_id']);
        if ($destino->is($origen)) {
            $this->rechazar('destino_piso_id', 'Elija otro piso.');
        }
        if ($destino->estaDadoDeBaja()) {
            $this->rechazar('destino_piso_id', 'El piso destino está dado de baja.');
        }
        if ($destino->hijos()->whereNull('dado_de_baja_en')->exists()) {
            $this->rechazar('destino_piso_id', 'El piso destino ya tiene ambientes: elija un piso vacío o cree uno nuevo.');
        }
        if ($this->dispositivos($destino)->isNotEmpty()) {
            $this->rechazar('destino_piso_id', 'El piso destino tiene equipos en su área común: reubíquelos primero.');
        }
        $this->sinRepetidos($origen, $destino);

        return $destino;
    }

    /** Ambientes vigentes del piso, sin el área común. */
    private function ambientes(Piso $piso): Collection
    {
        return $piso->hijos()->whereNull('dado_de_baja_en')->orderBy('nombre')->get();
    }

    /** Equipos vigentes en el piso (incluida su área común y los montados en racks). */
    private function dispositivos(Piso $piso): Collection
    {
        return Dispositivo::query()
            ->whereIn('ambiente_id', $piso->ambientes()->whereNull('dado_de_baja_en')->select('id'))
            ->where('estado', '!=', Dispositivo::DADO_DE_BAJA)
            ->with('modelo.tipo', 'ambiente')
            ->orderBy('id')
            ->get();
    }

    /**
     * Cables vigentes entre equipos del piso, y los que salen hacia otro piso.
     *
     * @param  list<int>  $ids
     * @return array{0: int, 1: int}
     */
    private function cables(array $ids): array
    {
        $extremos = DB::table('extremos_conexion')
            ->join('conexiones', 'conexiones.id', '=', 'extremos_conexion.conexion_id')
            ->join('interfaces', 'interfaces.id', '=', 'extremos_conexion.interfaz_id')
            ->whereNull('conexiones.fin_en')
            ->whereIn('conexiones.id', DB::table('extremos_conexion')
                ->join('interfaces', 'interfaces.id', '=', 'extremos_conexion.interfaz_id')
                ->whereIn('interfaces.dispositivo_id', $ids)
                ->select('extremos_conexion.conexion_id'))
            ->get(['conexiones.id', 'interfaces.dispositivo_id'])
            ->groupBy('id');
        $externos = $extremos->filter(fn ($lados) => $lados->contains(fn ($l) => ! in_array($l->dispositivo_id, $ids, true)))->count();

        return [$extremos->count() - $externos, $externos];
    }

    /**
     * Imagen de fondo con el ajuste del piso de origen (sin imagen: posición en cero).
     *
     * @return array<string, mixed>
     */
    private function fondo(Piso $origen, ?string $ruta): array
    {
        return [
            'plano_fondo_ruta' => $ruta,
            'plano_fondo_x' => (int) $origen->plano_fondo_x,
            'plano_fondo_y' => (int) $origen->plano_fondo_y,
            'plano_fondo_ancho' => $origen->plano_fondo_ancho,
        ];
    }

    /** Sin guardar: lo hace quien cambia la versión del plano. */
    private function dibujar(Piso $piso, ?array $dibujo): void
    {
        $piso->forceFill(['plano_dibujo' => $dibujo, 'plano_dibujo_version' => $piso->plano_dibujo_version + 1]);
    }

    /** Copia del ambiente que todavía está en el piso de origen, para componer su nombre anterior. */
    private function conPiso(Ambiente $ambiente, Piso $piso): Ambiente
    {
        return (clone $ambiente)->setRelation('piso', $piso);
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
