<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use Illuminate\Database\Eloquent\Model;

/**
 * Puntos de quiebre de un cable dibujado en una vista de la topología física. Es solo presentación.
 */
class TrazoCable extends Model
{
    protected $table = 'trazos_cables';

    protected $fillable = ['vista', 'enlace', 'puntos'];

    protected function casts(): array
    {
        return ['puntos' => 'array'];
    }

    /**
     * @return array<string, list<array{x: int, y: int}>>
     */
    public static function deVista(string $vista): array
    {
        return self::where('vista', $vista)->pluck('puntos', 'enlace')->all();
    }

    /**
     * Sin puntos, el cable vuelve a su forma automática.
     *
     * @param  list<array{x: int|float, y: int|float}>  $puntos
     */
    public static function guardar(string $vista, string $enlace, array $puntos): void
    {
        if ($puntos === []) {
            self::where('vista', $vista)->where('enlace', $enlace)->delete();

            return;
        }
        self::updateOrCreate(
            ['vista' => $vista, 'enlace' => $enlace],
            ['puntos' => array_map(fn (array $p) => ['x' => (int) round($p['x']), 'y' => (int) round($p['y'])], $puntos)],
        );
    }
}
