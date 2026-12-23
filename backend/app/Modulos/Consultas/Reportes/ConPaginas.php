<?php

namespace App\Modulos\Consultas\Reportes;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

trait ConPaginas
{
    /** @return array{data: array, meta: array<string, int>, resumen: array} */
    private function pagina(LengthAwarePaginator $pagina, Closure $fila, array $resumen): array
    {
        return [
            'data' => $pagina->getCollection()->map($fila)->values()->all(),
            'meta' => [
                'current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(),
                'total' => $pagina->total(), 'per_page' => $pagina->perPage(),
            ],
            'resumen' => $resumen,
        ];
    }
}
