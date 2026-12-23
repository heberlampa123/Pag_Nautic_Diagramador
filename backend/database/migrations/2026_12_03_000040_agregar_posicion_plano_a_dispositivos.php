<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posición del dispositivo en el plano de su piso (RF-35): relativa al contenedor
 * de su ambiente, o al lienzo del piso si está en el área común (RN-25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->integer('plano_x')->nullable()->after('unidades_rack');
            $table->integer('plano_y')->nullable()->after('plano_x');
        });
    }

    public function down(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->dropColumn(['plano_x', 'plano_y']);
        });
    }
};
