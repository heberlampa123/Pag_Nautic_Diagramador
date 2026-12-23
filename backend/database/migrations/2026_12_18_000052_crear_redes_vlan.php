<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Red de cada VLAN en un router (su subinterfaz): puerta de enlace y DHCP propios. La VLAN 1 es la de los
 * puertos sin configurar, como en todo switch; se agrega donde ya se usan VLAN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redes_vlan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->foreignId('vlan_id')->constrained('vlans')->cascadeOnDelete();
            $table->string('ip_lan', 45);
            $table->smallInteger('prefijo_lan');
            $table->boolean('dhcp_activo')->default(true);
            $table->string('dhcp_inicio', 45)->nullable();
            $table->string('dhcp_fin', 45)->nullable();
            $table->string('dns', 45)->nullable();
            $table->timestamps();
            $table->unique(['dispositivo_id', 'vlan_id']);
        });
        $dominios = DB::table('vlans')->distinct()->pluck('dominio_direccionamiento_id');
        foreach ($dominios as $dominio) {
            DB::table('vlans')->insertOrIgnore([
                'dominio_direccionamiento_id' => $dominio, 'numero' => 1, 'nombre' => 'Predeterminada', 'color' => '#94a3b8',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('redes_vlan');
    }
};
