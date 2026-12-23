<?php

namespace App\Modulos\TopologiaLogica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** VLAN de un dominio de direccionamiento; su número no se repite en el dominio (RN-48). */
#[Fillable(['dominio_direccionamiento_id', 'numero', 'nombre', 'color'])]
class Vlan extends Model
{
    use Auditable;

    /** Colores que se proponen, distintos del azul y el naranja con que se dibujan el cobre y la fibra. */
    public const PALETA = [
        '#16a34a', '#db2777', '#eab308', '#7c3aed', '#06b6d4', '#92400e', '#84cc16', '#f472b6', '#0f766e', '#a78bfa', '#a16207', '#4ade80',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $vlan) => $vlan->color ??= self::colorLibre($vlan->dominio_direccionamiento_id));
    }

    /** El primero de la paleta que ninguna VLAN del dominio usa; si ya se usaron todos, se repiten en orden. */
    private static function colorLibre(int $dominioId): string
    {
        $usados = self::where('dominio_direccionamiento_id', $dominioId)->pluck('color');

        return collect(self::PALETA)->diff($usados)->first() ?? self::PALETA[$usados->count() % count(self::PALETA)];
    }

    public function dominio(): BelongsTo
    {
        return $this->belongsTo(DominioDireccionamiento::class, 'dominio_direccionamiento_id');
    }

    public function subredes(): HasMany
    {
        return $this->hasMany(Subred::class);
    }

    public function puertosAcceso(): HasMany
    {
        return $this->hasMany(Interfaz::class, 'vlan_acceso_id');
    }

    /** Puertos troncales que la transportan (RN-29). */
    public function puertosTroncales(): BelongsToMany
    {
        return $this->belongsToMany(Interfaz::class, 'interfaz_vlan');
    }

    public function puertosNativa(): HasMany
    {
        return $this->hasMany(Interfaz::class, 'vlan_nativa_id');
    }

    /** Interfaces lógicas de VLAN o subinterfaces de esta VLAN (RF-23). */
    public function interfacesLogicas(): HasMany
    {
        return $this->hasMany(Interfaz::class, 'vlan_id');
    }

    /** Su red en cada router. */
    public function redesRouter(): HasMany
    {
        return $this->hasMany(RedVlan::class);
    }

    public function redesWifi(): HasMany
    {
        return $this->hasMany(RedInalambrica::class);
    }

    /** La usa una subred, un puerto, una interfaz lógica, un router o una red Wi-Fi. */
    public function enUso(): bool
    {
        return $this->subredes()->exists() || $this->puertosAcceso()->exists() || $this->puertosTroncales()->exists()
            || $this->interfacesLogicas()->exists() || $this->puertosNativa()->exists()
            || $this->redesRouter()->exists() || $this->redesWifi()->exists();
    }
}
