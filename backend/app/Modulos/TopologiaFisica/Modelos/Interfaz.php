<?php

namespace App\Modulos\TopologiaFisica\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Puerto (interfaz física) o interfaz lógica de un dispositivo (RF-11, RF-23).
 */
#[Fillable(['transceptor', 'habilitada', 'direccion_mac'])]
class Interfaz extends Model
{
    use Auditable;

    protected $table = 'interfaces';

    protected function casts(): array
    {
        return ['posicion' => 'integer', 'tiene_caras' => 'boolean', 'habilitada' => 'boolean', 'es_gestion' => 'boolean'];
    }

    /** Extremos de cable que usaron o usan este puerto; los activos están conectados. */
    public function extremos(): HasMany
    {
        return $this->hasMany(ExtremoConexion::class);
    }

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class);
    }

    /** Solo un puerto físico de cobre o fibra de un equipo activo lleva transceptor (RN-39). */
    public function admiteTransceptor(): bool
    {
        return $this->clase === 'fisica' && ! $this->tiene_caras && in_array($this->medio, ['cobre', 'fibra'], true);
    }

    /** Los pasivos y el puerto de consola no tienen MAC. */
    public function admiteMac(): bool
    {
        return $this->clase === 'fisica' && ! $this->tiene_caras && $this->medio !== 'consola';
    }

    /** VLAN de una interfaz lógica de VLAN o de una subinterfaz (RF-23). */
    public function vlan(): BelongsTo
    {
        return $this->belongsTo(Vlan::class);
    }

    public function vlanAcceso(): BelongsTo
    {
        return $this->belongsTo(Vlan::class, 'vlan_acceso_id');
    }

    public function vlanNativa(): BelongsTo
    {
        return $this->belongsTo(Vlan::class, 'vlan_nativa_id');
    }

    /** VLAN que transporta un puerto troncal (RF-40). */
    public function vlansPermitidas(): BelongsToMany
    {
        return $this->belongsToMany(Vlan::class, 'interfaz_vlan')->orderBy('numero');
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'padre_id');
    }

    public function agregacion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'agregacion_id');
    }

    public function miembros(): HasMany
    {
        return $this->hasMany(self::class, 'agregacion_id')->orderBy('posicion');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionIp::class)->orderBy('direccion');
    }

    /** Puerto de un equipo activo que puede llevar VLAN: físico de cobre o fibra, o una agregación (RF-40). */
    public function admiteVlan(): bool
    {
        return ($this->clase === 'fisica' && ! $this->tiene_caras && in_array($this->medio, ['cobre', 'fibra'], true))
            || $this->tipo_logico === 'agregacion';
    }

    /** VLAN a la que pertenece por sí misma: la de acceso o la de la interfaz lógica. */
    public function vlanPropiaId(): ?int
    {
        return $this->modo_puerto === 'acceso' ? $this->vlan_acceso_id : $this->vlan_id;
    }
}
