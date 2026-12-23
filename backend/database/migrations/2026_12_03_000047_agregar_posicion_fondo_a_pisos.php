<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posición y ancho de la imagen de fondo del plano: se ajusta debajo de los ambientes (el alto sigue la proporción).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pisos', function (Blueprint $table) {
            $table->integer('plano_fondo_x')->default(0)->after('plano_fondo_ruta');
            $table->integer('plano_fondo_y')->default(0)->after('plano_fondo_x');
            $table->integer('plano_fondo_ancho')->nullable()->after('plano_fondo_y');
        });
    }

    public function down(): void
    {
        Schema::table('pisos', function (Blueprint $table) {
            $table->dropColumn(['plano_fondo_x', 'plano_fondo_y', 'plano_fondo_ancho']);
        });
    }
};
