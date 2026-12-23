<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla unidades_organizacionales (Infraestructura): Carreras, direcciones y unidades de la universidad (RF-42).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unidades_organizacionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('padre_id')->nullable()->constrained('unidades_organizacionales')->nullOnDelete();
            $table->string('nombre', 150);
            $table->string('codigo', 30)->nullable()->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unidades_organizacionales');
    }
};
