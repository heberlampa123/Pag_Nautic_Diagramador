<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla extremos_conexion (Topología física): Los dos extremos de cada conexión, con su cara (RN-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extremos_conexion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conexion_id')->constrained('conexiones')->cascadeOnDelete();
            $table->foreignId('interfaz_id')->constrained('interfaces');
            $table->enum('cara', ['unica', 'frontal', 'posterior'])->default('unica');
            $table->char('extremo', 1); // C-07
            $table->boolean('activo')->default(true);
            $table->unique(['conexion_id', 'extremo']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE extremos_conexion ADD CONSTRAINT extremos_conexion_extremo_valido CHECK (extremo IN ('a', 'b'))
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX extremos_un_cable_por_cara ON extremos_conexion (interfaz_id, cara) WHERE activo
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('extremos_conexion');
    }
};
