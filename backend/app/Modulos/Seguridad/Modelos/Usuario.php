<?php

namespace App\Modulos\Seguridad\Modelos;

use App\Compartido\Traits\Auditable;
use App\Modulos\Seguridad\Servicios\ServicioPermisos;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['nombre', 'usuario', 'correo', 'password', 'activo', 'debe_cambiar_password'])]
#[Hidden(['password', 'remember_token'])]
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use Auditable, HasApiTokens, HasFactory, Notifiable;

    protected $table = 'usuarios';

    /** Datos técnicos de cada inicio de sesión; esos eventos se auditan aparte. */
    protected array $auditoriaExcluir = ['remember_token', 'intentos_fallidos', 'bloqueado_hasta', 'ultimo_acceso'];

    /** @var list<string>|null permisos efectivos, calculados una vez por petición */
    private ?array $permisosEfectivos = null;

    /** Verifica en el servidor si el usuario tiene el permiso (RNF-03). */
    public function tienePermiso(string $codigo): bool
    {
        $this->permisosEfectivos ??= app(ServicioPermisos::class)->codigosEfectivos($this);

        return in_array($codigo, $this->permisosEfectivos, true);
    }

    /** @var array<string, list<array{0: string, 1: int|null}>> ámbitos por permiso, por petición */
    private array $ambitosPorPermiso = [];

    /** @return list<array{0: string, 1: int|null}> ámbitos donde tiene el permiso */
    public function ambitosCon(string $codigo): array
    {
        return $this->ambitosPorPermiso[$codigo] ??= app(ServicioPermisos::class)->ambitosCon($this, $codigo);
    }

    /**
     * ¿Tiene el permiso sobre ese lugar? Un ámbito incluye todo lo que está debajo
     * (ej. Encargado de red en el Edificio A puede editar sus pisos y ambientes).
     */
    public function tienePermisoEn(string $codigo, string $tipo = 'institucion', ?int $id = null): bool
    {
        return app(ServicioPermisos::class)->puedeEn($this->ambitosCon($codigo), $tipo, $id);
    }

    protected static function newFactory(): UsuarioFactory
    {
        return UsuarioFactory::new();
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
            'debe_cambiar_password' => 'boolean',
            'bloqueado_hasta' => 'datetime',
            'ultimo_acceso' => 'datetime',
        ];
    }

    public function asignacionesRol(): HasMany
    {
        return $this->hasMany(AsignacionRol::class);
    }

    public function permisosExcepcionales(): HasMany
    {
        return $this->hasMany(PermisoExcepcional::class);
    }
}
