<?php

namespace App\Modulos\Dispositivos\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Dispositivo del inventario, incluidos racks y elementos pasivos (RF-10, RF-37).
 * El código interno lo asigna ServicioDispositivos y no cambia (RN-01).
 */
#[Fillable([
    'nombre', 'codigo_patrimonial', 'numero_serie', 'direccion_mac', 'nombre_stack', 'atributos',
    'fecha_adquisicion', 'proveedor', 'garantia_hasta',
])]
class Dispositivo extends Model
{
    use Auditable;

    public const DADO_DE_BAJA = 'dado_de_baja';

    public const EN_ALMACEN = 'en_almacen';

    public const EN_USO = 'en_uso';

    /** Estados con los que puede registrarse; la baja es un cambio posterior (RN-33). */
    public const ESTADOS_ALTA = ['en_almacen', 'en_uso', 'en_mantenimiento', 'averiado'];

    /** Transiciones de estado permitidas (RN-33, tabla 13.1). La baja es final. */
    public const TRANSICIONES = [
        'en_almacen' => ['en_uso', self::DADO_DE_BAJA],
        'en_uso' => ['en_almacen', 'en_mantenimiento', 'averiado', self::DADO_DE_BAJA],
        'en_mantenimiento' => ['en_uso', 'en_almacen', 'averiado', self::DADO_DE_BAJA],
        'averiado' => ['en_mantenimiento', self::DADO_DE_BAJA],
        self::DADO_DE_BAJA => [],
    ];

    public const ETIQUETAS_ESTADO = [
        'en_almacen' => 'En almacén', 'en_uso' => 'En uso', 'en_mantenimiento' => 'En mantenimiento',
        'averiado' => 'Averiado', self::DADO_DE_BAJA => 'Dado de baja',
    ];

    protected $table = 'dispositivos';

    /** @var list<string> */
    protected array $auditoriaExcluir = ['version_bloqueo', 'plano_x', 'plano_y'];

    protected function casts(): array
    {
        return [
            'atributos' => 'array',
            'fecha_adquisicion' => 'date:Y-m-d',
            'garantia_hasta' => 'date:Y-m-d',
            'version_bloqueo' => 'integer',
            'capacidad_rack_u' => 'integer',
            'posicion_rack_u' => 'integer',
            'unidades_rack' => 'integer',
            'plano_x' => 'integer',
            'plano_y' => 'integer',
        ];
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(ModeloDispositivo::class, 'modelo_dispositivo_id');
    }

    public function fabricante(): BelongsTo
    {
        return $this->belongsTo(Fabricante::class);
    }

    public function ambiente(): BelongsTo
    {
        return $this->belongsTo(Ambiente::class);
    }

    public function custodio(): BelongsTo
    {
        return $this->belongsTo(Custodio::class);
    }

    /** Rack donde está montado (RF-12). */
    public function rack(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rack_id');
    }

    /** Equipos montados en este rack, de arriba abajo (RF-06). */
    public function montados(): HasMany
    {
        return $this->hasMany(self::class, 'rack_id')->orderByDesc('posicion_rack_u');
    }

    public function interfaces(): HasMany
    {
        return $this->hasMany(Interfaz::class)->orderBy('posicion')->orderBy('id');
    }

    public function mantenimientos(): HasMany
    {
        return $this->hasMany(Mantenimiento::class)->orderByDesc('fecha_inicio')->orderByDesc('id');
    }

    public function adjuntos(): MorphMany
    {
        return $this->morphMany(Adjunto::class, 'adjuntable', 'adjuntable_tipo', 'adjuntable_id')->orderBy('id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EventoDispositivo::class);
    }

    /** Los que no están dados de baja. */
    public function scopeVigentes(Builder $consulta): Builder
    {
        return $consulta->where('estado', '!=', self::DADO_DE_BAJA);
    }

    public function estaDadoDeBaja(): bool
    {
        return $this->estado === self::DADO_DE_BAJA;
    }

    /** "U10" o "U10–U11" */
    public function posicionesEnRack(): string
    {
        $hasta = $this->posicion_rack_u + $this->unidades_rack - 1;

        return $hasta === $this->posicion_rack_u ? "U{$hasta}" : "U{$this->posicion_rack_u}–U{$hasta}";
    }

    /** Los elementos pasivos no son activos fijos y no requieren código (RN-02). */
    public function pendienteDeCodigo(): bool
    {
        return $this->codigo_patrimonial === null && ! $this->modelo->tipo->es_pasivo;
    }
}
