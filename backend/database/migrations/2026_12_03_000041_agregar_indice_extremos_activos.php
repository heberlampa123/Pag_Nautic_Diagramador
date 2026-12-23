<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RN-05 en la base: cada cara de una interfaz admite como máximo una conexión activa,
 * aunque dos usuarios conecten el mismo puerto a la vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX extremos_conexion_cara_activa ON extremos_conexion (interfaz_id, cara) WHERE activo');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS extremos_conexion_cara_activa');
    }
};
