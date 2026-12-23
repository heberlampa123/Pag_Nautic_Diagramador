<?php

namespace App\Compartido;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;

/** La base guarda en UTC; los días que elige y lee el usuario son los de Bolivia. */
final class Fechas
{
    public const ZONA = 'America/La_Paz';

    /** Reglas de ?desde y ?hasta. */
    public const REGLAS = ['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde']];

    public const MENSAJES = ['hasta.after_or_equal' => 'La fecha «Hasta» va después de «Desde».'];

    public static function hoy(): Carbon
    {
        return Carbon::now(self::ZONA)->startOfDay();
    }

    /** "18/12/2026 17:05" */
    public static function texto(?Carbon $fecha): string
    {
        return $fecha ? $fecha->copy()->setTimezone(self::ZONA)->format('d/m/Y H:i') : '';
    }

    /** @return array<string, string> el periodo elegido, para el encabezado de una exportación */
    public static function textoFiltros(array $f): array
    {
        $dia = fn (string $campo) => isset($f[$campo]) ? Carbon::parse($f[$campo])->format('d/m/Y') : null;

        return array_filter(['Desde' => $dia('desde'), 'Hasta' => $dia('hasta')]);
    }

    /** Días completos, ambos incluidos. */
    public static function entre(Builder $consulta, string $columna, ?string $desde, ?string $hasta): Builder
    {
        return $consulta
            ->when($desde, fn ($q) => $q->where($columna, '>=', Carbon::parse($desde, self::ZONA)->utc()))
            ->when($hasta, fn ($q) => $q->where($columna, '<', Carbon::parse($hasta, self::ZONA)->addDay()->utc()));
    }
}
