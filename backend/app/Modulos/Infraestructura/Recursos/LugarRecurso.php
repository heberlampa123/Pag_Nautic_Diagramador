<?php

namespace App\Modulos\Infraestructura\Recursos;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sede, edificio, piso o ambiente con los mismos campos base, para navegar por niveles.
 */
class LugarRecurso extends JsonResource
{
    private bool $conRuta = false;

    /** Incluye la ruta de navegación (Sede › Edificio › ...) hasta este lugar. */
    public function conRuta(): static
    {
        $this->conRuta = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $lugar = $this->resource;

        return [
            'id' => $lugar->id,
            'nivel' => $lugar::NIVEL,
            'nombre' => $lugar->nombre,
            'codigo' => $lugar->codigo ?? null,
            'dado_de_baja' => $lugar->estaDadoDeBaja(),
            'dado_de_baja_en' => $lugar->dado_de_baja_en?->toIso8601String(),
            'puede_gestionar' => app(ServicioAccesoInfraestructura::class)->puedeGestionar($request->user(), $lugar::NIVEL, $lugar->id),
            'hijos_count' => $this->whenHas('hijos_count'),
            $this->mergeWhen($lugar instanceof Sede, fn () => ['direccion' => $lugar->direccion]),
            $this->mergeWhen($lugar instanceof Piso, fn () => ['nivel_piso' => $lugar->nivel]),
            $this->mergeWhen($lugar instanceof Ambiente, fn () => [
                'tipo' => ['id' => $lugar->tipo->id, 'nombre' => $lugar->tipo->nombre, 'es_tecnico' => $lugar->tipo->es_tecnico],
                'es_area_comun' => $lugar->es_area_comun,
                'puede_registrar' => $request->user()->can('create', [Dispositivo::class, $lugar->id]),
                'es_tecnico_principal' => $lugar->es_tecnico_principal,
                'unidad' => $lugar->unidad ? ['id' => $lugar->unidad->id, 'nombre' => $lugar->unidad->nombre, 'activo' => $lugar->unidad->activo] : null,
            ]),
            'ruta' => $this->when($this->conRuta, fn () => $this->ruta()),
        ];
    }

    /** @return list<array{nivel: string, id: int, nombre: string}> de la sede hasta este lugar */
    private function ruta(): array
    {
        $ruta = [];
        for ($lugar = $this->resource; $lugar; $lugar = $lugar instanceof Sede ? null : $lugar->padre) {
            array_unshift($ruta, ['nivel' => $lugar::NIVEL, 'id' => $lugar->id, 'nombre' => $lugar->nombre]);
        }

        return $ruta;
    }
}
