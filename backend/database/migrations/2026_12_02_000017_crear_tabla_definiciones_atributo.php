<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla definiciones_atributo (Inventario): Atributos técnicos configurables por tipo (RNF-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('definiciones_atributo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tipo_dispositivo_id')->constrained('tipos_dispositivo')->cascadeOnDelete();
            $table->string('clave', 50);
            $table->string('etiqueta', 100);
            $table->enum('tipo_dato', ['texto', 'numero', 'entero', 'booleano', 'fecha', 'lista']);
            $table->boolean('obligatorio')->default(false);
            $table->jsonb('opciones')->nullable();
            $table->smallInteger('orden')->default(0);
            $table->timestamps();
            $table->unique(['tipo_dispositivo_id', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('definiciones_atributo');
    }
};
