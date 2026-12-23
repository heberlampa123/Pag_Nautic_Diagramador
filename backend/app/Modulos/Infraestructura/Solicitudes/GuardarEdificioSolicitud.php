<?php

namespace App\Modulos\Infraestructura\Solicitudes;

use App\Modulos\Infraestructura\Modelos\Edificio;
use Illuminate\Validation\Rule;

class GuardarEdificioSolicitud extends SolicitudLugar
{
    protected function claseLugar(): string
    {
        return Edificio::class;
    }

    protected function parametroLugar(): string
    {
        return 'edificio';
    }

    protected function parametroPadre(): ?string
    {
        return $this->lugar() ? null : 'sede';
    }

    public function rules(): array
    {
        $sedeId = $this->padre()?->id;

        return [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('edificios')->where('sede_id', $sedeId)->ignore($this->lugar())],
            'codigo' => ['required', 'string', 'max:20', Rule::unique('edificios')->where('sede_id', $sedeId)->ignore($this->lugar())],
        ];
    }
}
