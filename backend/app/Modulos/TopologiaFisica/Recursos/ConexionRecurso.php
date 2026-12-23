<?php

namespace App\Modulos\TopologiaFisica\Recursos;

use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Conexión vista desde un dispositivo: su puerto y el otro extremo.
 * Sin dispositivo de referencia, «propio» es el extremo a.
 *
 * @mixin Conexion
 */
class ConexionRecurso extends JsonResource
{
    public static ?int $desde = null;

    public function toArray(Request $request): array
    {
        $extremos = $this->extremos;
        $propio = $extremos->first(fn ($e) => $e->interfaz->dispositivo_id === self::$desde) ?? $extremos->first();
        $otro = $extremos->first(fn ($e) => $e->id !== $propio->id);

        return [
            'id' => $this->id,
            'cable' => [
                'tipo_id' => $this->tipo_cable_id,
                'tipo' => $this->tipoCable->nombre,
                'medio' => $this->tipoCable->medio,
                'categoria_id' => $this->categoria_cable_id,
                'categoria' => $this->categoriaCable?->nombre,
            ],
            'tramo' => $this->tramo,
            'etiqueta' => $this->etiqueta,
            'longitud_m' => $this->longitud_m === null ? null : (float) $this->longitud_m,
            'es_cruzado' => $this->es_cruzado,
            'color' => $this->color,
            'inicio_en' => $this->inicio_en?->toIso8601String(),
            'fin_en' => $this->fin_en?->toIso8601String(),
            'motivo_fin' => $this->motivo_fin,
            'incompleta' => $this->estaVigente() && $this->estaIncompleta(),
            'propio' => $this->extremo($propio),
            'otro' => $this->extremo($otro),
            'puede_gestionar' => $this->estaVigente()
                && $request->user()->can('conectar', $propio->interfaz->dispositivo)
                && $request->user()->can('conectar', $otro->interfaz->dispositivo),
        ];
    }

    private function extremo(ExtremoConexion $e): array
    {
        $d = $e->interfaz->dispositivo;

        return [
            'interfaz_id' => $e->interfaz_id,
            'puerto' => $e->interfaz->nombre,
            'cara' => $e->cara,
            'dispositivo' => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'codigo_interno' => $d->codigo_interno,
                'estado' => $d->estado,
                'ambiente_id' => $d->ambiente_id,
                'ubicacion' => "{$d->ambiente->piso->edificio->nombre} / {$d->ambiente->piso->nombre} / {$d->ambiente->nombre}",
            ],
        ];
    }
}
