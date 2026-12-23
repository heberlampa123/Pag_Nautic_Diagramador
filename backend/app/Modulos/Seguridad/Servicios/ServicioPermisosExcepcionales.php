<?php

namespace App\Modulos\Seguridad\Servicios;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permisos excepcionales (RF-31, RN-14): solo un administrador los otorga, nunca a sí
 * mismo, por 30 días como máximo. Se renuevan otorgando uno nuevo con otro motivo.
 */
class ServicioPermisosExcepcionales
{
    public function __construct(private ServicioAuditoria $auditoria) {}

    public function otorgar(array $datos, Usuario $actor): PermisoExcepcional
    {
        $usuario = Usuario::findOrFail($datos['usuario_id']);
        $inicia = Carbon::parse($datos['inicia_en']);
        $finaliza = Carbon::parse($datos['finaliza_en']);
        $ambitoId = $datos['ambito_tipo'] === 'institucion' ? null : (int) $datos['ambito_id'];
        $permisoId = Permiso::where('codigo', $datos['permiso'])->value('id');

        if ($usuario->is($actor)) {
            $this->rechazar('usuario_id', 'No puede otorgarse permisos excepcionales a sí mismo.');
        }
        if (! $usuario->activo) {
            $this->rechazar('usuario_id', 'El usuario está desactivado.');
        }

        return DB::transaction(function () use ($usuario, $actor, $datos, $inicia, $finaliza, $ambitoId, $permisoId) {
            $usuario->newQuery()->whereKey($usuario->id)->lockForUpdate()->first();

            $superpuesto = PermisoExcepcional::where('usuario_id', $usuario->id)
                ->where('permiso_id', $permisoId)
                ->where('ambito_tipo', $datos['ambito_tipo'])
                ->where(fn ($q) => $ambitoId === null ? $q->whereNull('ambito_id') : $q->where('ambito_id', $ambitoId))
                ->whereNull('revocado_en')
                ->where('inicia_en', '<', $finaliza)
                ->where('finaliza_en', '>', $inicia)
                ->exists();
            if ($superpuesto) {
                $this->rechazar('inicia_en', 'Ya tiene ese permiso en ese ámbito para parte de ese periodo. Para renovar, haga empezar el nuevo cuando termine el actual.');
            }

            return PermisoExcepcional::create([
                'usuario_id' => $usuario->id,
                'permiso_id' => $permisoId,
                'ambito_tipo' => $datos['ambito_tipo'],
                'ambito_id' => $ambitoId,
                'inicia_en' => $inicia,
                'finaliza_en' => $finaliza,
                'motivo' => $datos['motivo'],
                'otorgado_por' => $actor->id,
            ]);
        });
    }

    /** La revocación tiene efecto inmediato. */
    public function revocar(PermisoExcepcional $permiso, Usuario $actor, string $motivo): void
    {
        if (in_array($permiso->estado(), ['revocado', 'vencido'], true)) {
            $this->rechazar('motivo_revocacion', 'El permiso ya no está activo.');
        }

        $permiso->forceFill([
            'revocado_en' => now(),
            'revocado_por' => $actor->id,
            'motivo_revocacion' => $motivo,
        ])->save();
    }

    /**
     * Deja en la auditoría los permisos que vencieron y aún no se registraron.
     * El permiso deja de aplicarse solo al vencer; esto solo lo registra.
     */
    public function registrarVencidos(): int
    {
        $registrados = Auditoria::where('evento', 'permiso_vencido')
            ->where('auditable_tipo', (new PermisoExcepcional)->getMorphClass())
            ->select('auditable_id');

        $vencidos = PermisoExcepcional::enEstado('vencido')->whereNotIn('id', $registrados)->get();

        foreach ($vencidos as $permiso) {
            $this->auditoria->registrar('permiso_vencido', $permiso, nuevos: [
                'finaliza_en' => $permiso->finaliza_en->toIso8601String(),
            ]);
        }

        return $vencidos->count();
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
