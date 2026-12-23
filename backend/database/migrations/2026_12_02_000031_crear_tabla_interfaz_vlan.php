<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla interfaz_vlan (Topología lógica): VLAN permitidas en un puerto troncal (RF-40).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interfaz_vlan', function (Blueprint $table) {
            $table->foreignId('interfaz_id')->constrained('interfaces')->cascadeOnDelete();
            $table->foreignId('vlan_id')->constrained('vlans')->cascadeOnDelete();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE interfaz_vlan ADD PRIMARY KEY (interfaz_id, vlan_id)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('interfaz_vlan');
    }
};
