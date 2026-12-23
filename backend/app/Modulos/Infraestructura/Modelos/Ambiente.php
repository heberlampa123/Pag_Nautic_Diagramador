<?php

namespace App\Modulos\Infraestructura\Modelos;

use App\Compartido\Traits\Auditable;
use App\Compartido\Traits\DadoDeBaja;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Oficina, laboratorio, sala de servidores, etc. Cada piso tiene además un
 * ambiente "Áreas comunes" creado por el sistema (RF-06).
 */
#[Fillable(['nombre', 'codigo', 'tipo_ambiente_id', 'unidad_organizacional_id'])]
class Ambiente extends Model
{
    use Auditable, DadoDeBaja;

    public const NIVEL = 'ambiente';

    protected $table = 'ambientes';

    protected function casts(): array
    {
        return [
            'es_area_comun' => 'boolean',
            'es_tecnico_principal' => 'boolean',
        ];
    }

    public function piso(): BelongsTo
    {
        return $this->belongsTo(Piso::class);
    }

    public function padre(): BelongsTo
    {
        return $this->piso();
    }

    /** Unidad responsable del ambiente (RF-42). */
    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_organizacional_id');
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoAmbiente::class, 'tipo_ambiente_id');
    }
}
