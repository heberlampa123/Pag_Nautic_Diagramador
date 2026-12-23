<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enlaces del modo lógico: se documentan aparte del cableado físico, aunque pueden apuntar a la
 * conexión física que los soporta. Cada interfaz participa en un solo enlace lógico.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enlaces_logicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interfaz_a_id')->constrained('interfaces')->cascadeOnDelete();
            $table->foreignId('interfaz_b_id')->constrained('interfaces')->cascadeOnDelete();
            $table->foreignId('tipo_cable_id')->constrained('tipos_cable')->restrictOnDelete();
            $table->foreignId('conexion_id')->nullable()->constrained('conexiones')->nullOnDelete();
            $table->string('descripcion', 255)->nullable();
            $table->timestamps();
            $table->unique('interfaz_a_id');
            $table->unique('interfaz_b_id');
            $table->index('conexion_id');
        });
        DB::statement('ALTER TABLE enlaces_logicos ADD CONSTRAINT enlaces_logicos_extremos_distintos CHECK (interfaz_a_id <> interfaz_b_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('enlaces_logicos');
    }
};
