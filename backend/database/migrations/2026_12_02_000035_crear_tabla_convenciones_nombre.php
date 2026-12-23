<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla convenciones_nombre (Topología física): Patrones de nomenclatura (RF-46).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('convenciones_nombre', function (Blueprint $table) {
            $table->id();
            $table->enum('objetivo', ['dispositivo', 'punto_red', 'cable', 'rack'])->unique();
            $table->string('patron', 150);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('convenciones_nombre');
    }
};
