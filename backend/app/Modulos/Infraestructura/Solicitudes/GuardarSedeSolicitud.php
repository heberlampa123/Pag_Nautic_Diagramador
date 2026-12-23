<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use App\Modulos\Infraestructura\Modelos\Sede;
use Illuminate\Validation\Rule;

class GuardarSedeSolicitud extends SolicitudLugar
{
    protected function claseLugar(): string
    {
        return Sede::class;
    }

    protected function parametroLugar(): string
    {
        return 'sede';
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('sedes')->ignore($this->lugar())],
            'codigo' => ['required', 'string', 'max:20', Rule::unique('sedes')->ignore($this->lugar())],
            'direccion' => ['nullable', 'string', 'max:255'],
        ];
    }
}
