<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla tipos_ambiente (Infraestructura): Catálogo de tipos de ambiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_ambiente', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80)->unique();
            $table->boolean('es_tecnico')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_ambiente');
    }
};
