<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** El inventario como tabla para exportar, con las columnas de la lista y los datos de la ficha. */
class ListadoInventario
{
    public function hoja(Builder $equipos, Usuario $usuario): Hoja
    {
        $veCustodios = $usuario->can('viewAny', Custodio::class);
        $columnas = [
            'Nombre', 'Tipo', 'Código interno', 'Código patrimonial', 'Marca', 'Modelo', 'N.º de serie', 'MAC', 'Estado',
            'Sede', 'Edificio', 'Piso', 'Ambiente', 'Rack', ...($veCustodios ? ['Custodio'] : []), 'Garantía hasta',
        ];

        return new Hoja('Equipos', $columnas, (clone $equipos)->toBase()->getCountForPagination(), fn () => $equipos
            ->with('modelo.tipo', 'fabricante', 'ambiente.piso.edificio.sede', 'custodio', 'rack')
            ->orderBy('nombre')->orderBy('id')->lazy(500)
            ->map(fn (Dispositivo $d) => [
                $d->nombre, $d->modelo->tipo->nombre, $d->codigo_interno,
                $d->pendienteDeCodigo() ? 'Pendiente' : $d->codigo_patrimonial,
                $d->fabricante->nombre, $d->modelo->nombre, $d->numero_serie, $d->direccion_mac ? Str::upper($d->direccion_mac) : null,
                Dispositivo::ETIQUETAS_ESTADO[$d->estado],
                $d->ambiente?->piso->edificio->sede->nombre, $d->ambiente?->piso->edificio->nombre, $d->ambiente?->piso->nombre,
                $d->ambiente->nombre ?? 'Por ubicar',
                $d->rack ? "{$d->rack->nombre}, {$d->posicionesEnRack()}" : null,
                ...($veCustodios ? [$d->custodio?->nombre_completo] : []),
                $d->garantia_hasta?->format('d/m/Y'),
            ]), ancha: ['Nombre', 'Ambiente', 'Modelo'], ocultasEnPdf: ['Código interno', 'Sede', 'MAC', 'Rack', 'Garantía hasta']);
    }
}
