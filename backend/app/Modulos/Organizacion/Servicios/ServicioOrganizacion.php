<?php

namespace App\Modulos\Organizacion\Servicios;

use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unidades organizacionales y custodios (RF-42, RN-38). Nada se elimina: se desactiva
 * y conserva su historial.
 */
class ServicioOrganizacion
{
    public function crearUnidad(array $datos): UnidadOrganizacional
    {
        $this->validarPadre(null, $datos['padre_id'] ?? null);

        return UnidadOrganizacional::create($datos);
    }

    public function actualizarUnidad(UnidadOrganizacional $unidad, array $datos): UnidadOrganizacional
    {
        $this->validarPadre($unidad, $datos['padre_id'] ?? null);
        $unidad->update($datos);

        return $unidad;
    }

    /** Solo si ya no tiene subunidades, custodios ni ambientes activos: primero se reasignan. */
    public function desactivarUnidad(UnidadOrganizacional $unidad): void
    {
        if (! $unidad->activo) {
            $this->rechazar('unidad', 'La unidad ya está inactiva.');
        }
        if ($unidad->subunidades()->where('activo', true)->exists()) {
            $this->rechazar('unidad', 'Primero desactive las unidades que dependen de ella.');
        }
        if ($unidad->custodios()->where('activo', true)->exists()) {
            $this->rechazar('unidad', 'Tiene custodios activos: cámbielos de unidad o desactívelos.');
        }
        if ($unidad->ambientes()->whereNull('dado_de_baja_en')->exists()) {
            $this->rechazar('unidad', 'Es responsable de ambientes: asígneles otra unidad.');
        }

        $unidad->forceFill(['activo' => false])->save();
    }

    public function activarUnidad(UnidadOrganizacional $unidad): void
    {
        if ($unidad->activo) {
            $this->rechazar('unidad', 'La unidad ya está activa.');
        }
        if ($unidad->padre && ! $unidad->padre->activo) {
            $this->rechazar('unidad', 'Primero active la unidad de la que depende.');
        }

        $unidad->forceFill(['activo' => true])->save();
    }

    public function crearCustodio(array $datos): Custodio
    {
        $this->exigirUnidadActiva($datos['unidad_organizacional_id']);

        return Custodio::create($datos);
    }

    public function actualizarCustodio(Custodio $custodio, array $datos): Custodio
    {
        if ((int) $datos['unidad_organizacional_id'] !== $custodio->unidad_organizacional_id) {
            $this->exigirUnidadActiva($datos['unidad_organizacional_id']);
        }
        $custodio->update($datos);

        return $custodio;
    }

    /**
     * Se desvincula: queda inactivo con su historial y no puede elegirse en dispositivos nuevos.
     * Antes hay que reasignar los equipos a su cargo.
     */
    public function desactivarCustodio(Custodio $custodio): void
    {
        if (! $custodio->activo) {
            $this->rechazar('custodio', 'El custodio ya está inactivo.');
        }
        if ($custodio->equipos()->exists()) {
            $this->rechazar('custodio', 'Tiene dispositivos a su cargo: asígnelos a otro custodio primero.');
        }
        $custodio->forceFill(['activo' => false])->save();
    }

    public function activarCustodio(Custodio $custodio): void
    {
        if ($custodio->activo) {
            $this->rechazar('custodio', 'El custodio ya está activo.');
        }
        if (! $custodio->unidad->activo) {
            $this->rechazar('custodio', 'Su unidad está inactiva: cámbielo de unidad primero.');
        }
        $custodio->forceFill(['activo' => true])->save();
    }

    /** La unidad superior debe estar activa y no puede ser la misma ni una que dependa de ella. */
    private function validarPadre(?UnidadOrganizacional $unidad, ?int $padreId): void
    {
        if ($padreId === null || $padreId === $unidad?->padre_id) {
            return;
        }
        if ($unidad && in_array($padreId, $unidad->idsDescendientes(), true)) {
            $this->rechazar('padre_id', 'Una unidad no puede depender de sí misma ni de una que depende de ella.');
        }
        if (! DB::table('unidades_organizacionales')->where('id', $padreId)->value('activo')) {
            $this->rechazar('padre_id', 'La unidad superior está inactiva.');
        }
    }

    private function exigirUnidadActiva(int $unidadId): void
    {
        if (! UnidadOrganizacional::whereKey($unidadId)->where('activo', true)->exists()) {
            $this->rechazar('unidad_organizacional_id', 'La unidad está inactiva.');
        }
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
