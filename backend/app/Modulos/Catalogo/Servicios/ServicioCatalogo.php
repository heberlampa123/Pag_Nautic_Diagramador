<?php

namespace App\Modulos\Catalogo\Servicios;

use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Categorías, tipos y atributos técnicos (RF-08). Solo se elimina lo que no está en uso.
 */
class ServicioCatalogo
{
    public function eliminarCategoria(CategoriaDispositivo $categoria): void
    {
        if ($categoria->tipos()->exists()) {
            $this->rechazar('categoria', 'La categoría tiene tipos de dispositivo: cámbielos de categoría primero.');
        }
        $categoria->delete();
    }

    public function crearTipo(array $datos): TipoDispositivo
    {
        return DB::transaction(function () use ($datos) {
            $tipo = TipoDispositivo::create(Arr::except($datos, 'atributos'));
            $this->guardarAtributos($tipo, $datos['atributos']);

            return $tipo;
        });
    }

    public function actualizarTipo(TipoDispositivo $tipo, array $datos): TipoDispositivo
    {
        return DB::transaction(function () use ($tipo, $datos) {
            $tipo->fill(Arr::except($datos, 'atributos'));
            // De esto dependen los puertos (caras) y la ubicación de los dispositivos ya registrados.
            foreach (['es_pasivo', 'es_rack'] as $campo) {
                if ($tipo->isDirty($campo) && $this->tieneModelos($tipo)) {
                    $this->rechazar($campo, 'No puede cambiarse: el tipo ya tiene modelos.');
                }
            }
            $tipo->save();
            $this->guardarAtributos($tipo, $datos['atributos']);

            return $tipo;
        });
    }

    public function eliminarTipo(TipoDispositivo $tipo): void
    {
        if ($this->tieneModelos($tipo)) {
            $this->rechazar('tipo', 'El tipo tiene modelos registrados y no puede eliminarse.');
        }
        DB::transaction(function () use ($tipo) {
            // Uno por uno, para que la auditoría registre cada eliminación.
            $tipo->atributos()->get()->each->delete();
            $tipo->delete();
        });
    }

    /** @param  list<array{id?: int|null, etiqueta: string, tipo_dato: string, obligatorio: bool, opciones?: list<string>|null}>  $atributos */
    private function guardarAtributos(TipoDispositivo $tipo, array $atributos): void
    {
        ksort($atributos); // validated() puede devolverlos en otro orden
        $actuales = $tipo->atributos()->get()->keyBy('id');

        foreach ($actuales->except(array_filter(array_column($atributos, 'id'))) as $quitado) {
            if ($this->valoresUsados($quitado) !== []) {
                $this->rechazar('atributos', "«{$quitado->etiqueta}» tiene valores en dispositivos y no puede quitarse.");
            }
            $quitado->delete();
            $actuales->forget($quitado->id);
        }

        $claves = $actuales->pluck('clave')->all();
        foreach (array_values($atributos) as $orden => $datos) {
            $valores = [
                'etiqueta' => $datos['etiqueta'],
                'tipo_dato' => $datos['tipo_dato'],
                'obligatorio' => $datos['obligatorio'],
                'opciones' => $datos['tipo_dato'] === 'lista' ? array_values(array_unique($datos['opciones'])) : null,
                'orden' => $orden,
            ];
            $actual = $actuales->get($datos['id'] ?? 0);
            if ($actual) {
                $this->validarCambio($actual, $valores, $orden);
                $actual->update($valores);
            } else {
                $clave = $this->generarClave($datos['etiqueta'], $claves);
                $claves[] = $clave;
                $tipo->atributos()->create(['clave' => $clave] + $valores);
            }
        }
    }

    /** Con valores guardados no cambia el tipo de dato ni se quitan opciones en uso. */
    private function validarCambio(DefinicionAtributo $atributo, array $valores, int $posicion): void
    {
        $cambiaTipo = $atributo->tipo_dato !== $valores['tipo_dato'];
        $quitadas = array_diff($atributo->opciones ?? [], $valores['opciones'] ?? []);
        if (! $cambiaTipo && $quitadas === []) {
            return;
        }
        $usados = $this->valoresUsados($atributo);
        if ($cambiaTipo && $usados !== []) {
            $this->rechazar("atributos.{$posicion}.tipo_dato", 'No puede cambiarse: hay dispositivos con valores de este atributo.');
        }
        $enUso = array_intersect($quitadas, $usados);
        if ($enUso !== []) {
            $this->rechazar("atributos.{$posicion}.opciones", 'Opciones en uso por dispositivos: '.implode(', ', $enUso).'.');
        }
    }

    /** @return list<string> valores distintos guardados en los dispositivos de ese tipo */
    private function valoresUsados(DefinicionAtributo $atributo): array
    {
        return DB::table('dispositivos')
            ->join('modelos_dispositivo', 'modelos_dispositivo.id', '=', 'dispositivos.modelo_dispositivo_id')
            ->where('modelos_dispositivo.tipo_dispositivo_id', $atributo->tipo_dispositivo_id)
            ->selectRaw('dispositivos.atributos ->> ? as valor', [$atributo->clave])
            ->distinct()
            ->pluck('valor')
            ->reject(fn ($valor) => $valor === null)
            ->values()
            ->all();
    }

    /** "Memoria RAM (GB)" → memoria_ram_gb; única dentro del tipo. */
    private function generarClave(string $etiqueta, array $usadas): string
    {
        $base = Str::limit(Str::slug($etiqueta, '_'), 45, '') ?: 'atributo';
        $clave = $base;
        for ($n = 2; in_array($clave, $usadas, true); $n++) {
            $clave = "{$base}_{$n}";
        }

        return $clave;
    }

    private function tieneModelos(TipoDispositivo $tipo): bool
    {
        return DB::table('modelos_dispositivo')->where('tipo_dispositivo_id', $tipo->id)->exists();
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
