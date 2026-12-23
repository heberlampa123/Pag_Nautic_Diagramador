<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla custodios (Infraestructura): Funcionarios a cargo de dispositivos (RF-42, RN-38).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custodios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unidad_organizacional_id')->constrained('unidades_organizacionales');
            $table->string('nombre_completo', 150);
            $table->string('cargo', 150)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custodios');
    }
};
