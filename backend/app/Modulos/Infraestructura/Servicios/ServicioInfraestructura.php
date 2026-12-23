<?php

namespace App\Modulos\Infraestructura\Servicios;

use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Estructura física Sede › Edificio › Piso › Ambiente (RF-06, RF-07).
 * Cada piso tiene un ambiente "Áreas comunes" creado por el sistema, y uno solo.
 * Nada se elimina: se da de baja y se conserva su historial.
 */
class ServicioInfraestructura
{
    public function crearSede(array $datos): Sede
    {
        return Sede::create($datos);
    }

    public function crearEdificio(Sede $sede, array $datos): Edificio
    {
        $this->exigirActivo($sede);

        return $sede->edificios()->create($datos);
    }

    /** El piso nace con su ambiente "Áreas comunes". */
    public function crearPiso(Edificio $edificio, array $datos): Piso
    {
        $this->exigirActivo($edificio);

        return DB::transaction(function () use ($edificio, $datos) {
            $piso = $edificio->pisos()->create($datos);

            $areaComun = new Ambiente([
                'nombre' => TipoAmbiente::AREAS_COMUNES,
                'tipo_ambiente_id' => TipoAmbiente::where('nombre', TipoAmbiente::AREAS_COMUNES)->value('id'),
            ]);
            $areaComun->es_area_comun = true;
            $piso->ambientes()->save($areaComun);

            return $piso;
        });
    }

    public function crearAmbiente(Piso $piso, array $datos): Ambiente
    {
        $this->exigirActivo($piso);

        return DB::transaction(function () use ($piso, $datos) {
            $ambiente = $piso->ambientes()->make($datos);

            return $this->guardarAmbiente($ambiente, (bool) ($datos['es_tecnico_principal'] ?? false));
        });
    }

    public function actualizar(Model $lugar, array $datos): Model
    {
        if ($lugar instanceof Ambiente) {
            return DB::transaction(function () use ($lugar, $datos) {
                if ($lugar->es_area_comun) {
                    $this->rechazar('nombre', 'El ambiente "Áreas comunes" lo administra el sistema y no se modifica.');
                }
                $lugar->fill($datos);

                return $this->guardarAmbiente($lugar, (bool) ($datos['es_tecnico_principal'] ?? false));
            });
        }

        $lugar->update($datos);

        return $lugar;
    }

    /** Solo si no tiene nada activo debajo. */
    public function darDeBaja(Model $lugar): void
    {
        if ($lugar->estaDadoDeBaja()) {
            $this->rechazar('lugar', 'Ya está dado de baja.');
        }
        if ($lugar instanceof Ambiente && $lugar->es_area_comun) {
            $this->rechazar('lugar', 'El ambiente "Áreas comunes" se da de baja junto con su piso.');
        }
        if (! $lugar instanceof Ambiente && $lugar->hijos()->activos()->exists()) {
            $this->rechazar('lugar', 'Primero dé de baja lo que contiene.');
        }
        $ambientes = match (true) {
            $lugar instanceof Ambiente => [$lugar->id],
            $lugar instanceof Piso => $lugar->ambientes()->pluck('id')->all(), // su área común
            default => [],
        };
        if (DB::table('dispositivos')->whereIn('ambiente_id', $ambientes)->where('estado', '!=', 'dado_de_baja')->exists()) {
            $this->rechazar('lugar', 'Tiene dispositivos: reubíquelos primero.');
        }

        DB::transaction(function () use ($lugar) {
            if ($lugar instanceof Piso) {
                $lugar->ambientes()->where('es_area_comun', true)->get()->each->darDeBaja();
            }
            if ($lugar instanceof Ambiente && $lugar->es_tecnico_principal) {
                $lugar->forceFill(['es_tecnico_principal' => false]);
            }
            $lugar->darDeBaja();
        });
    }

    /** Solo si lo que lo contiene está activo. */
    public function reactivar(Model $lugar): void
    {
        if (! $lugar->estaDadoDeBaja()) {
            $this->rechazar('lugar', 'No está dado de baja.');
        }
        if (! $lugar instanceof Sede && $lugar->padre->estaDadoDeBaja()) {
            $this->rechazar('lugar', 'Primero reactive el lugar que lo contiene.');
        }

        DB::transaction(function () use ($lugar) {
            $lugar->reactivar();
            if ($lugar instanceof Piso) {
                $lugar->ambientes()->where('es_area_comun', true)->get()->each->reactivar();
            }
        });
    }

    /**
     * Solo un ambiente técnico (sala de servidores, cuarto de telecomunicaciones) puede ser
     * el principal, y hay uno por edificio: marcar otro desmarca el anterior (RF-07).
     */
    private function guardarAmbiente(Ambiente $ambiente, bool $principal): Ambiente
    {
        $tipo = TipoAmbiente::find($ambiente->tipo_ambiente_id);
        if ($tipo?->nombre === TipoAmbiente::AREAS_COMUNES) {
            $this->rechazar('tipo_ambiente_id', 'Ese tipo lo usa solo el sistema.');
        }
        if ($principal && ! $tipo?->es_tecnico) {
            $this->rechazar('es_tecnico_principal', 'Solo un ambiente técnico puede ser el principal del edificio.');
        }

        $ambiente->es_tecnico_principal = $principal && $tipo->es_tecnico;
        $ambiente->save();

        if ($ambiente->es_tecnico_principal) {
            $edificioId = $ambiente->piso->edificio_id;
            Ambiente::whereKeyNot($ambiente->id)
                ->where('es_tecnico_principal', true)
                ->whereHas('piso', fn ($q) => $q->where('edificio_id', $edificioId))
                ->get()
                ->each(fn (Ambiente $otro) => $otro->forceFill(['es_tecnico_principal' => false])->save());
        }

        return $ambiente;
    }

    private function exigirActivo(Model $padre): void
    {
        if ($padre->estaDadoDeBaja()) {
            $this->rechazar('lugar', 'No se puede registrar dentro de un lugar dado de baja.');
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
