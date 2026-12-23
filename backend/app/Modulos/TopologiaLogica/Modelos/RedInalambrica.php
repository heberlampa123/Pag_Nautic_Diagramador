<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['ssid', 'seguridad', 'clave', 'banda', 'canal', 'vlan_id', 'activa'])]
#[Hidden(['clave'])]
class RedInalambrica extends Model
{
    use Auditable;

    protected $table = 'redes_inalambricas';

    protected function casts(): array
    {
        return ['clave' => 'encrypted', 'canal' => 'integer', 'activa' => 'boolean'];
    }

    public function emisor(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class, 'dispositivo_id');
    }

    public function vlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class);
    }

    public function asociaciones(): HasMany
    {
        return $this->hasMany(AsociacionInalambrica::class);
    }
}
