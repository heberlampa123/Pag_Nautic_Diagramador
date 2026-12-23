<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla modelos_dispositivo (Inventario): Modelos con su plantilla de puertos (RF-09, RF-50).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modelos_dispositivo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tipo_dispositivo_id')->constrained('tipos_dispositivo');
            $table->foreignId('fabricante_id')->constrained('fabricantes');
            $table->string('nombre', 150);
            $table->smallInteger('unidades_rack')->nullable();
            $table->enum('estado_revision', ['aprobado', 'por_revisar'])->default('aprobado');
            $table->foreignId('creado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            $table->unique(['fabricante_id', 'nombre']);
            $table->unique(['id', 'fabricante_id']); // C-01
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modelos_dispositivo');
    }
};
