<?php

namespace Database\Seeders;

use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use Illuminate\Database\Seeder;

/**
 * Tipos de ambiente del análisis (RF-06). Los técnicos pueden ser el principal de su edificio.
 */
class TiposAmbienteSeeder extends Seeder
{
    /** nombre => es_tecnico */
    public const TIPOS = [
        'Aula' => false,
        'Oficina' => false,
        'Sala de servidores' => true,
        'Cuarto de telecomunicaciones' => true,
        'Laboratorio' => false,
        'Depósito' => false,
        'Otro' => false,
        TipoAmbiente::AREAS_COMUNES => false,
    ];

    public function run(): void
    {
        foreach (self::TIPOS as $nombre => $esTecnico) {
            TipoAmbiente::updateOrCreate(['nombre' => $nombre], ['es_tecnico' => $esTecnico]);
        }
    }
}
