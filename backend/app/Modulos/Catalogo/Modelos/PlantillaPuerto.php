<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Puerto de un modelo. Se copia a las interfaces de cada dispositivo al registrarlo (RF-11):
 * cambiarlo después no afecta a los ya registrados.
 */
#[Fillable(['nombre', 'posicion', 'medio', 'tiene_caras'])]
class PlantillaPuerto extends Model
{
    use Auditable;

    public const MEDIOS = ['cobre', 'fibra', 'inalambrico', 'consola'];

    protected $table = 'plantillas_puerto';

    protected function casts(): array
    {
        return ['posicion' => 'integer', 'tiene_caras' => 'boolean'];
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(ModeloDispositivo::class, 'modelo_dispositivo_id');
    }
}
