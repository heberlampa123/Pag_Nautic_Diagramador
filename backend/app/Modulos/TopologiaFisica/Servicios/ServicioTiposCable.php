<?php

namespace App\Modulos\TopologiaFisica\Servicios;

use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de tipos de cable y sus categorías (RF-55).
 * Lo que usan las conexiones no se borra ni cambia de medio: dejaría cables incompatibles.
 */
class ServicioTiposCable
{
    /** @param array{nombre: string, medio: string, categorias?: list<array{id?: int|null, nombre: string}>} $datos */
    public function guardar(array $datos, ?TipoCable $tipo = null): TipoCable
    {
        return DB::transaction(function () use ($datos, $tipo) {
            $tipo ??= new TipoCable;
            $tipo->fill(['nombre' => $datos['nombre'], 'medio' => $datos['medio']]);
            if ($tipo->exists && $tipo->isDirty('medio') && $tipo->conexiones()->exists()) {
                $this->rechazar('medio', 'No puede cambiarse el medio: el tipo ya se usa en conexiones.');
            }
            $tipo->save();
            $this->sincronizarCategorias($tipo, $datos['categorias'] ?? []);

            return $tipo->load('categorias')->loadCount('conexiones');
        });
    }

    public function eliminar(TipoCable $tipo): void
    {
        if ($tipo->conexiones()->exists()) {
            $this->rechazar('tipo', 'El tipo de cable se usa en conexiones y no puede eliminarse.');
        }
        DB::transaction(function () use ($tipo) {
            $tipo->categorias->each->delete();
            $tipo->delete();
        });
    }

    /** Actualiza las que traen id, crea las nuevas y borra las que faltan si no se usan. */
    private function sincronizarCategorias(TipoCable $tipo, array $categorias): void
    {
        $actuales = $tipo->categorias()->withCount('conexiones')->get()->keyBy('id');
        $quedan = collect($categorias)->pluck('id')->filter()->all();

        foreach ($actuales->except($quedan) as $quitada) {
            if ($quitada->conexiones_count > 0) {
                $this->rechazar('categorias', "La categoría «{$quitada->nombre}» se usa en conexiones y no puede quitarse.");
            }
            $quitada->delete();
        }
        foreach ($categorias as $categoria) {
            $existente = isset($categoria['id']) ? $actuales->get($categoria['id']) : null;
            if (isset($categoria['id']) && ! $existente) {
                $this->rechazar('categorias', 'Una de las categorías no pertenece a este tipo de cable.');
            }
            $existente ? $existente->update(['nombre' => $categoria['nombre']]) : $tipo->categorias()->create(['nombre' => $categoria['nombre']]);
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
