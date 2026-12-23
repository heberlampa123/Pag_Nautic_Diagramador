<?php

namespace App\Modulos\Catalogo\Modelos;

use App\Compartido\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tipo de dispositivo con su ícono y sus atributos técnicos (RF-08).
 */
#[Fillable(['categoria_dispositivo_id', 'nombre', 'icono', 'es_pasivo', 'es_rack', 'prefijo_nombre'])]
class TipoDispositivo extends Model
{
    use Auditable;

    /** Biblioteca de íconos; el frontend tiene el dibujo de cada uno (catalogo/iconos.ts). */
    public const ICONOS = [
        'pc', 'laptop', 'estacion_trabajo', 'router', 'switch', 'access_point', 'firewall', 'servidor', 'nas',
        'almacenamiento', 'rack', 'gabinete', 'patch_panel', 'odf', 'punto_red', 'impresora', 'telefono',
        'camara', 'ups', 'pdu', 'proyector', 'pantalla', 'antena', 'generico',
    ];

    protected $table = 'tipos_dispositivo';

    protected function casts(): array
    {
        return ['es_pasivo' => 'boolean', 'es_rack' => 'boolean'];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaDispositivo::class, 'categoria_dispositivo_id');
    }

    public function atributos(): HasMany
    {
        return $this->hasMany(DefinicionAtributo::class)->orderBy('orden')->orderBy('id');
    }

    public function modelos(): HasMany
    {
        return $this->hasMany(ModeloDispositivo::class);
    }
}
