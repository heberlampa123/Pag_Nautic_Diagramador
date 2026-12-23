<?php

namespace App\Modulos\Consultas\Servicios;

use Closure;

/** Una tabla de una exportación. Las filas se leen al escribir el archivo. */
final readonly class Hoja
{
    /**
     * @param  list<string>  $columnas
     * @param  Closure(): iterable<int, list<string|int|float|null>>  $filas
     * @param  list<string>  $ancha  columnas con textos largos, en Excel
     * @param  list<string>  $ocultasEnPdf  las que no caben en una hoja impresa
     */
    public function __construct(
        public string $titulo,
        public array $columnas,
        public int $cantidad,
        public Closure $filas,
        public array $ancha = [],
        public array $ocultasEnPdf = [],
    ) {}
}
