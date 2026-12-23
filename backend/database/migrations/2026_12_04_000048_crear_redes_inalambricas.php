<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wi-Fi: redes que emite un router o AP y los equipos (laptops, etc.) conectados a ellas.
 * Un cliente está en una sola red a la vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redes_inalambricas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->string('ssid', 32);
            $table->enum('seguridad', ['abierta', 'wpa2', 'wpa3']);
            // Cifrada por la aplicación (no es un hash: el técnico puede volver a consultarla).
            $table->text('clave')->nullable();
            $table->enum('banda', ['2.4', '5']);
            $table->smallInteger('canal')->nullable();
            $table->foreignId('vlan_id')->nullable()->constrained('vlans')->nullOnDelete();
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['dispositivo_id', 'ssid']);
        });

        Schema::create('asociaciones_inalambricas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->unique()->constrained('dispositivos')->cascadeOnDelete();
            $table->foreignId('red_inalambrica_id')->constrained('redes_inalambricas')->cascadeOnDelete();
            $table->foreignId('interfaz_id')->constrained('interfaces')->cascadeOnDelete();
            $table->foreignId('conectado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            $table->index('red_inalambrica_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asociaciones_inalambricas');
        Schema::dropIfExists('redes_inalambricas');
    }
};
