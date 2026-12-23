<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla tipos_cable (Topología física): Catálogo de tipos de cable (RF-55).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_cable', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80)->unique();
            $table->enum('medio', ['cobre', 'fibra', 'consola']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_cable');
    }
};
