<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla categorias_cable (Topología física): Categorías de cada tipo de cable (Cat6, OM3, OS2…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_cable', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tipo_cable_id')->constrained('tipos_cable')->cascadeOnDelete();
            $table->string('nombre', 50);
            $table->timestamps();
            $table->unique(['tipo_cable_id', 'nombre']);
            $table->unique(['id', 'tipo_cable_id']); // C-02
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categorias_cable');
    }
};
