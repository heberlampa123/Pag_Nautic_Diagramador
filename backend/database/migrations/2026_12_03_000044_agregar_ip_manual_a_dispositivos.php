<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IP manual del equipo, puesta desde su detalle. La asignación por interfaz, DHCP y VLAN
 * (asignaciones_ip) queda para una versión futura.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->string('direccion_ip', 45)->nullable()->after('direccion_mac');
        });
    }

    public function down(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->dropColumn('direccion_ip');
        });
    }
};
