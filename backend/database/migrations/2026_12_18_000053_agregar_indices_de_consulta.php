<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Auditoría y movimientos por fecha y usuario (RF-41). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditorias', function (Blueprint $table) {
            $table->index('created_at', 'auditorias_fecha');
            $table->index(['usuario_id', 'created_at'], 'auditorias_usuario_fecha');
        });
        Schema::table('eventos_dispositivo', fn (Blueprint $table) => $table->index('ocurrido_en', 'eventos_dispositivo_fecha'));
    }

    public function down(): void
    {
        Schema::table('auditorias', function (Blueprint $table) {
            $table->dropIndex('auditorias_fecha');
            $table->dropIndex('auditorias_usuario_fecha');
        });
        Schema::table('eventos_dispositivo', fn (Blueprint $table) => $table->dropIndex('eventos_dispositivo_fecha'));
    }
};
