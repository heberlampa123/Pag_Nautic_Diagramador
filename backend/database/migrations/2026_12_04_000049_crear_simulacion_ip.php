<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IP como en una red real: cada equipo pide IP por DHCP o tiene IP estática; el router tiene su red LAN
 * con servidor DHCP y un puerto WAN; las IP entregadas por DHCP se guardan como concesiones.
 * Va aparte del direccionamiento institucional (subredes, asignaciones_ip), que no admite redes aisladas
 * con el mismo rango ni IP repetidas, justamente lo que aquí se detecta y se avisa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            // La IP estática sigue en direccion_ip; con DHCP la da el router.
            $table->enum('modo_ip', ['dhcp', 'estatica'])->default('dhcp')->after('direccion_ip');
            $table->smallInteger('prefijo_ip')->nullable()->after('modo_ip');
            $table->string('puerta_enlace_ip', 45)->nullable()->after('prefijo_ip');
            $table->string('dns_ip', 45)->nullable()->after('puerta_enlace_ip');
            // AP y switch: la que usan si no hay DHCP (la de su etiqueta).
            $table->string('ip_fabrica', 45)->nullable()->after('dns_ip');
        });
        DB::table('dispositivos')->whereNotNull('direccion_ip')->update(['modo_ip' => 'estatica']);

        Schema::create('configuraciones_router', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->unique()->constrained('dispositivos')->cascadeOnDelete();
            // Puerto que va hacia el proveedor u otro router; el resto son LAN (switch interno).
            $table->foreignId('interfaz_wan_id')->nullable()->constrained('interfaces')->nullOnDelete();
            $table->string('ip_lan', 45);
            $table->smallInteger('prefijo_lan');
            $table->boolean('dhcp_activo')->default(true);
            $table->string('dhcp_inicio', 45)->nullable();
            $table->string('dhcp_fin', 45)->nullable();
            $table->string('dns', 45)->nullable();
            // Su WAN llega al proveedor de internet.
            $table->boolean('salida_internet')->default(false);
            $table->timestamps();
        });

        Schema::create('concesiones_dhcp', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->unique()->constrained('dispositivos')->cascadeOnDelete();
            $table->foreignId('servidor_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->string('direccion', 45);
            $table->timestamps();
            $table->unique(['servidor_id', 'direccion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('concesiones_dhcp');
        Schema::dropIfExists('configuraciones_router');
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->dropColumn(['modo_ip', 'prefijo_ip', 'puerta_enlace_ip', 'dns_ip', 'ip_fabrica']);
        });
    }
};
