<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla plantillas_puerto (Inventario): Puertos que trae cada modelo; se copian a interfaces al registrar (RF-11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plantillas_puerto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modelo_dispositivo_id')->constrained('modelos_dispositivo')->cascadeOnDelete();
            $table->string('nombre', 50);
            $table->smallInteger('posicion');
            $table->enum('medio', ['cobre', 'fibra', 'inalambrico', 'consola']);
            $table->boolean('tiene_caras')->default(false);
            $table->timestamps();
            $table->unique(['modelo_dispositivo_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plantillas_puerto');
    }
};
