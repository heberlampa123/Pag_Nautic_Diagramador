<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla edificios (Infraestructura): Edificios de cada sede.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edificios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sede_id')->constrained('sedes');
            $table->string('nombre', 150);
            $table->string('codigo', 20);
            $table->timestamp('dado_de_baja_en')->nullable();
            $table->timestamps();
            $table->unique(['sede_id', 'nombre']);
            $table->unique(['sede_id', 'codigo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('edificios');
    }
};
