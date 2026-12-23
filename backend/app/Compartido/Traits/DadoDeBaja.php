<?php

namespace App\Compartido\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * Baja lógica con la columna dado_de_baja_en: el registro se conserva con su historial.
 */
trait DadoDeBaja
{
    public function initializeDadoDeBaja(): void
    {
        $this->mergeCasts(['dado_de_baja_en' => 'datetime']);
    }

    public function scopeActivos(Builder $consulta): void
    {
        $consulta->whereNull($this->qualifyColumn('dado_de_baja_en'));
    }

    public function estaDadoDeBaja(): bool
    {
        return $this->dado_de_baja_en !== null;
    }

    public function darDeBaja(): void
    {
        $this->forceFill(['dado_de_baja_en' => now()])->save();
    }

    public function reactivar(): void
    {
        $this->forceFill(['dado_de_baja_en' => null])->save();
    }
}
