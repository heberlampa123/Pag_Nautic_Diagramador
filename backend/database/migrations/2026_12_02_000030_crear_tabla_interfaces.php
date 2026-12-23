<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla interfaces (Topología física): Interfaces físicas (puertos) y lógicas de cada dispositivo (RF-11, RF-23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interfaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->string('nombre', 50);
            $table->enum('clase', ['fisica', 'logica']);
            $table->enum('medio', ['cobre', 'fibra', 'inalambrico', 'consola', 'virtual']);
            $table->smallInteger('posicion')->nullable();
            $table->boolean('tiene_caras')->default(false);
            $table->enum('tipo_logico', ['vlan', 'subinterfaz', 'agregacion', 'loopback'])->nullable();
            $table->foreignId('padre_id')->nullable()->constrained('interfaces')->cascadeOnDelete();
            $table->foreignId('agregacion_id')->nullable()->constrained('interfaces')->nullOnDelete();
            $table->foreignId('vlan_id')->nullable()->constrained('vlans')->nullOnDelete();
            $table->string('transceptor', 80)->nullable();
            $table->boolean('habilitada')->default(true);
            $table->boolean('es_gestion')->default(false);
            $table->enum('modo_puerto', ['acceso', 'troncal'])->nullable();
            $table->foreignId('vlan_acceso_id')->nullable()->constrained('vlans')->nullOnDelete();
            $table->foreignId('vlan_nativa_id')->nullable()->constrained('vlans')->nullOnDelete();
            $table->timestamps();
            $table->unique(['dispositivo_id', 'nombre']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE interfaces ADD CONSTRAINT interfaces_logica_coherente CHECK ((clase = 'fisica' AND tipo_logico IS NULL) OR (clase = 'logica' AND tipo_logico IS NOT NULL))
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE interfaces ADD CONSTRAINT interfaces_modo_acceso CHECK (modo_puerto IS DISTINCT FROM 'acceso' OR vlan_acceso_id IS NOT NULL)
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE interfaces ADD CONSTRAINT interfaces_modo_troncal CHECK (modo_puerto IS DISTINCT FROM 'troncal' OR vlan_nativa_id IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('interfaces');
    }
};
