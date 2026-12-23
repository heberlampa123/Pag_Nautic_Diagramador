<?php

namespace App\Compartido\Traits;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Registra en la auditoría cada creación, modificación y eliminación del modelo
 * con sus valores anterior y nuevo (RNF-04).
 *
 * El modelo puede declarar:
 *  - protected array $auditoriaExcluir = [...]  columnas que no se registran (ruido técnico).
 * Las columnas ocultas ($hidden, ej. password) se registran como "(oculto)".
 */
trait Auditable
{
    private const SIEMPRE_EXCLUIDAS = ['created_at', 'updated_at'];

    public static function bootAuditable(): void
    {
        static::created(fn (Model $modelo) => $modelo->auditar('creado', null, $modelo->valoresAuditables(array_keys($modelo->getAttributes()))));

        static::updated(function (Model $modelo) {
            $campos = $modelo->camposAuditables(array_keys($modelo->getChanges()));
            if ($campos === []) {
                return;
            }
            $modelo->auditar('actualizado', $modelo->valoresAuditables($campos, original: true), $modelo->valoresAuditables($campos));
        });

        static::deleted(fn (Model $modelo) => $modelo->auditar('eliminado', $modelo->valoresAuditables(array_keys($modelo->getAttributes()), original: true), null));
    }

    public function auditorias(): MorphMany
    {
        return $this->morphMany(Auditoria::class, 'auditable', 'auditable_tipo', 'auditable_id');
    }

    protected function auditar(string $evento, ?array $anteriores, ?array $nuevos): void
    {
        if (! ServicioAuditoria::enPausa()) {
            app(ServicioAuditoria::class)->registrar($evento, $this, $anteriores, $nuevos);
        }
    }

    /** @param  list<string>  $campos */
    protected function camposAuditables(array $campos): array
    {
        $excluir = [...self::SIEMPRE_EXCLUIDAS, ...($this->auditoriaExcluir ?? [])];

        return array_values(array_diff($campos, $excluir));
    }

    /** @param  list<string>  $campos */
    protected function valoresAuditables(array $campos, bool $original = false): array
    {
        $valores = [];
        foreach ($this->camposAuditables($campos) as $campo) {
            $valor = $original ? $this->getOriginal($campo) : $this->getAttribute($campo);
            $valores[$campo] = in_array($campo, $this->getHidden(), true) && $valor !== null ? Auditoria::OCULTO : $valor;
        }

        return $valores;
    }
}
