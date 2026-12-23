<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dominios de direccionamiento (RF-51). Siempre queda uno por defecto: el que se usa
 * cuando una sede no tiene un espacio de direcciones propio.
 */
class ServicioDominios
{
    /** @param array{nombre: string, por_defecto?: bool} $datos */
    public function guardar(array $datos, ?DominioDireccionamiento $dominio = null): DominioDireccionamiento
    {
        return DB::transaction(function () use ($datos, $dominio) {
            $dominio ??= new DominioDireccionamiento;
            $porDefecto = (bool) ($datos['por_defecto'] ?? false);
            if ($dominio->por_defecto && ! $porDefecto) {
                $this->rechazar('por_defecto', 'Debe haber un dominio por defecto: marque otro como predeterminado.');
            }
            if ($porDefecto) {
                DominioDireccionamiento::where('por_defecto', true)->whereKeyNot($dominio->id)->get()
                    ->each(fn (DominioDireccionamiento $d) => $d->update(['por_defecto' => false]));
            }
            $dominio->fill(['nombre' => $datos['nombre'], 'por_defecto' => $porDefecto])->save();

            return $dominio->loadCount(['vlans', 'subredes']);
        });
    }

    public function eliminar(DominioDireccionamiento $dominio): void
    {
        if ($dominio->por_defecto) {
            $this->rechazar('dominio', 'El dominio por defecto no puede eliminarse.');
        }
        if ($dominio->vlans()->exists() || $dominio->subredes()->exists()) {
            $this->rechazar('dominio', 'El dominio tiene VLAN o subredes y no puede eliminarse.');
        }
        $dominio->delete();
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
