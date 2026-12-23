<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla categorias_dispositivo (Inventario): Categorías de dispositivos (4 iniciales, ampliables).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_dispositivo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorias_dispositivo');
    }
};
