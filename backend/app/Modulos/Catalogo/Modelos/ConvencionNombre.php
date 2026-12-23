<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Patrón de nombres de un tipo de elemento (RF-46). Sin registro se usa el predeterminado.
 */
#[Fillable(['objetivo', 'patron'])]
class ConvencionNombre extends Model
{
    use Auditable;

    /** objetivo => patrón predeterminado: corto, qué es y dónde está (PC-LAB1-05). El piso y el edificio se ven en la ubicación. */
    public const PREDETERMINADOS = [
        'dispositivo' => '{tipo}-{ambiente}-{n:2}',
        'punto_red' => '{edificio}-{piso}-{ambiente}-{n:3}',
        'rack' => '{tipo}-{ambiente}-{n:2}',
        'cable' => 'C-{edificio}-{n:4}',
    ];

    /** variable => [descripción, ejemplo]; {n} es el número correlativo, con sus dígitos: {n:2}. */
    public const VARIABLES = [
        'tipo' => ['Prefijo del tipo', 'SW'],
        'sede' => ['Código de la sede', 'CEN'],
        'edificio' => ['Código del edificio', 'B'],
        'piso' => ['Nivel del piso', '2'],
        'ambiente' => ['Código del ambiente o, si no tiene, su nombre abreviado', 'LAB3'],
        'n' => ['Número correlativo; {n:3} usa 3 dígitos', '1'],
    ];

    /** Dónde queda el nombre: [tabla, columna, largo máximo]. */
    public const DESTINOS = [
        'dispositivo' => ['dispositivos', 'nombre', 80],
        'punto_red' => ['dispositivos', 'nombre', 80],
        'rack' => ['dispositivos', 'nombre', 80],
        'cable' => ['conexiones', 'etiqueta', 50],
    ];

    protected $table = 'convenciones_nombre';

    public static function patronDe(string $objetivo): string
    {
        return self::where('objetivo', $objetivo)->value('patron') ?? self::PREDETERMINADOS[$objetivo];
    }

    /** @return list<string> un cable no tiene tipo de dispositivo */
    public static function variablesDe(string $objetivo): array
    {
        return array_values(array_diff(array_keys(self::VARIABLES), $objetivo === 'cable' ? ['tipo'] : []));
    }
}
