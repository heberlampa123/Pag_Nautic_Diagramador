<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla pisos (Infraestructura): Pisos o niveles de cada edificio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edificio_id')->constrained('edificios');
            $table->string('nombre', 100);
            $table->smallInteger('nivel');
            $table->string('plano_fondo_ruta', 255)->nullable();
            $table->timestamp('dado_de_baja_en')->nullable();
            $table->timestamps();
            $table->unique(['edificio_id', 'nivel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pisos');
    }
};
