<?php

namespace App\Modulos\Consultas\Reportes;

use App\Modulos\Consultas\Servicios\Hoja;
use Illuminate\Http\Request;

/** Un reporte en pantalla y, con los mismos filtros, listo para exportar. */
interface Reporte
{
    public function titulo(): string;

    /** @return array<string, mixed> cuerpo de la respuesta: data, resumen y, si va por páginas, meta */
    public function datos(Request $request): array;

    /** @return array<string, string> */
    public function filtros(Request $request): array;

    /** @return list<Hoja> la primera es la tabla que se ve en pantalla */
    public function hojas(Request $request): array;
}
