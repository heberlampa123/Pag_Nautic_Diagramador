<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla tipos_dispositivo (Inventario): Tipos de dispositivo con su ícono (RF-08).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_dispositivo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_dispositivo_id')->constrained('categorias_dispositivo');
            $table->string('nombre', 100)->unique();
            $table->string('icono', 60);
            $table->boolean('es_pasivo')->default(false);
            $table->boolean('es_rack')->default(false);
            $table->string('prefijo_nombre', 10)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_dispositivo');
    }
};
