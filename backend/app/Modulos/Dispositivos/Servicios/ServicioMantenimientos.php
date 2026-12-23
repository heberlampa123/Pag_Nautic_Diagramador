<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Modulos\Dispositivos\Modelos\Adjunto;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Modelos\Mantenimiento;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Mantenimientos con su evento en el historial (RF-15) y adjuntos de dispositivos y mantenimientos (RF-49).
 */
class ServicioMantenimientos
{
    public function __construct(private ServicioDispositivos $dispositivos) {}

    public function registrar(Dispositivo $dispositivo, array $datos, Usuario $autor): Mantenimiento
    {
        $this->dispositivos->exigirVigente($dispositivo);

        return DB::transaction(function () use ($dispositivo, $datos, $autor) {
            $mantenimiento = new Mantenimiento($this->datos($datos));
            $mantenimiento->dispositivo()->associate($dispositivo);
            $mantenimiento->responsable()->associate($autor);
            $mantenimiento->save();
            $dispositivo->eventos()->create([
                'tipo_evento' => 'mantenimiento',
                'motivo' => $mantenimiento->descripcion,
                'datos' => ['mantenimiento_id' => $mantenimiento->id, 'tipo' => $mantenimiento->tipo],
                'realizado_por' => $autor->id,
                'ocurrido_en' => now(),
            ]);

            return $mantenimiento;
        });
    }

    /** Por ejemplo, para cerrarlo con su fecha de fin y su resultado. */
    public function actualizar(Mantenimiento $mantenimiento, array $datos): Mantenimiento
    {
        $this->dispositivos->exigirVigente($mantenimiento->dispositivo);
        $mantenimiento->update($this->datos($datos));

        return $mantenimiento;
    }

    /** Hasta 5 archivos por dueño, en el disco privado. */
    public function adjuntar(Dispositivo|Mantenimiento $dueno, UploadedFile $archivo, Usuario $autor): Adjunto
    {
        $this->dispositivos->exigirVigente($dueno instanceof Mantenimiento ? $dueno->dispositivo : $dueno);

        return DB::transaction(function () use ($dueno, $archivo, $autor) {
            // Bloquea al dueño para que dos cargas a la vez no pasen del máximo.
            $dueno::query()->whereKey($dueno->getKey())->lockForUpdate()->first();
            if ($dueno->adjuntos()->count() >= Adjunto::MAXIMO) {
                $this->rechazar('archivo', 'Ya tiene '.Adjunto::MAXIMO.' archivos: elimine uno para subir otro.');
            }
            $ruta = $archivo->store("adjuntos/{$dueno->getMorphClass()}/{$dueno->getKey()}", 'local');
            $adjunto = new Adjunto;
            $adjunto->forceFill([
                'adjuntable_tipo' => $dueno->getMorphClass(),
                'adjuntable_id' => $dueno->getKey(),
                'ruta' => $ruta,
                'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
                'tipo_mime' => $archivo->getMimeType(),
                'tamano_bytes' => $archivo->getSize(),
                'subido_por' => $autor->id,
            ])->save();

            return $adjunto;
        });
    }

    public function eliminarAdjunto(Adjunto $adjunto): void
    {
        $this->dispositivos->exigirVigente($adjunto->dispositivo());
        $adjunto->delete();
        Storage::disk('local')->delete($adjunto->ruta);
    }

    /** Un mantenimiento interno no lleva proveedor. */
    private function datos(array $datos): array
    {
        return array_merge(['fecha_fin' => null, 'resultado' => null, 'proveedor' => null], $datos, $datos['tipo_ejecutor'] === 'interno' ? ['proveedor' => null] : []);
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
