<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plano dibujado en el sistema: muros, puertas, ventanas y escaleras. Se guarda como datos y la página lo dibuja en SVG.
 * Tiene su propia versión: mover un equipo no choca con quien está dibujando.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pisos', function (Blueprint $table) {
            $table->jsonb('plano_dibujo')->nullable();
            $table->unsignedBigInteger('plano_dibujo_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pisos', function (Blueprint $table) {
            $table->dropColumn(['plano_dibujo', 'plano_dibujo_version']);
        });
    }
};
