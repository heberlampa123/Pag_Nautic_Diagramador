<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use App\Modulos\Infraestructura\Modelos\Piso;
use Closure;

class GuardarPisoSolicitud extends SolicitudLugar
{
    protected function claseLugar(): string
    {
        return Piso::class;
    }

    protected function parametroLugar(): string
    {
        return 'piso';
    }

    protected function parametroPadre(): ?string
    {
        return $this->lugar() ? null : 'edificio';
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100'],
            'nivel' => ['required', 'integer', 'between:-10,200', $this->nivelLibre(...)],
        ];
    }

    /** Un piso dado de baja conserva su nivel: se indica reactivarlo en lugar de crear otro. */
    private function nivelLibre(string $atributo, mixed $valor, Closure $fallar): void
    {
        $ocupado = Piso::where('edificio_id', $this->padre()?->id)->where('nivel', $valor)
            ->when($this->lugar(), fn ($q, $piso) => $q->whereKeyNot($piso->id))
            ->first();
        if ($ocupado?->dado_de_baja_en) {
            $fallar("«{$ocupado->nombre}» tiene ese nivel y está dado de baja: márquelo con «Mostrar dados de baja» y reactívelo.");
        } elseif ($ocupado) {
            $fallar('Ya existe un piso con ese nivel en el edificio.');
        }
    }
}
