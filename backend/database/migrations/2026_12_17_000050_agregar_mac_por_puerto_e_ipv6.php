<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MAC de cada puerto (opcional) e IPv6 de los equipos y de la red local del router. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interfaces', function (Blueprint $table) {
            $table->macAddress('direccion_mac')->nullable()->unique();
        });
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->enum('modo_ipv6', ['ninguna', 'auto', 'manual'])->default('ninguna');
            $table->string('direccion_ipv6', 45)->nullable();
            $table->smallInteger('prefijo_ipv6')->nullable();
            $table->string('puerta_enlace_ipv6', 45)->nullable();
        });
        Schema::table('configuraciones_router', function (Blueprint $table) {
            // Siempre /64, como pide SLAAC; el router toma la dirección ::1.
            $table->string('red_ipv6', 45)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('configuraciones_router', fn (Blueprint $table) => $table->dropColumn('red_ipv6'));
        Schema::table('dispositivos', fn (Blueprint $table) => $table->dropColumn(['modo_ipv6', 'direccion_ipv6', 'prefijo_ipv6', 'puerta_enlace_ipv6']));
        Schema::table('interfaces', fn (Blueprint $table) => $table->dropColumn('direccion_mac'));
    }
};
