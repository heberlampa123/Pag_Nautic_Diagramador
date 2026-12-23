<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use App\Modulos\Catalogo\Modelos\TipoDispositivo;

/**
 * Edición de los datos propios. El modelo no cambia; la ubicación, el estado y el custodio cambian con su evento.
 */
class EditarDispositivoSolicitud extends SolicitudDispositivo
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('dispositivo'));
    }

    protected function tipo(): ?TipoDispositivo
    {
        return $this->route('dispositivo')->modelo->tipo;
    }

    public function rules(): array
    {
        return ['version' => ['required', 'integer']] + $this->reglasComunes();
    }
}
