<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla dispositivos (Inventario): Dispositivos del inventario, incluidos racks y elementos pasivos (RF-10, RF-37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_interno', 20)->unique();
            $table->string('codigo_patrimonial', 50)->nullable()->unique();
            $table->string('nombre', 80)->unique();
            $table->foreignId('modelo_dispositivo_id');
            $table->foreignId('fabricante_id');
            $table->string('numero_serie', 100)->nullable();
            $table->macAddress('direccion_mac')->nullable()->unique();
            $table->enum('estado', ['en_almacen', 'en_uso', 'en_mantenimiento', 'averiado', 'dado_de_baja'])->default('en_almacen');
            $table->foreignId('ambiente_id')->constrained('ambientes');
            $table->foreignId('rack_id')->nullable()->constrained('dispositivos')->nullOnDelete();
            $table->smallInteger('posicion_rack_u')->nullable();
            $table->smallInteger('unidades_rack')->nullable();
            $table->smallInteger('capacidad_rack_u')->nullable();
            $table->foreignId('custodio_id')->nullable()->constrained('custodios')->nullOnDelete();
            $table->foreignId('ap_referencia_id')->nullable()->constrained('dispositivos')->nullOnDelete();
            $table->string('nombre_stack', 80)->nullable();
            $table->jsonb('atributos')->default(DB::raw("'{}'::jsonb"));
            $table->date('fecha_adquisicion')->nullable();
            $table->string('proveedor', 150)->nullable();
            $table->date('garantia_hasta')->nullable();
            $table->string('referencia_baja', 100)->nullable();
            $table->bigInteger('version_bloqueo')->default(0);
            $table->foreignId('creado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            // C-01: la marca del dispositivo siempre es la de su modelo
            $table->foreign(['modelo_dispositivo_id', 'fabricante_id'], 'dispositivos_modelo_marca')
                ->references(['id', 'fabricante_id'])->on('modelos_dispositivo')->cascadeOnUpdate();
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX dispositivos_serie_por_marca ON dispositivos (fabricante_id, numero_serie) WHERE numero_serie IS NOT NULL
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE dispositivos ADD CONSTRAINT dispositivos_rack_completo CHECK ((rack_id IS NULL AND posicion_rack_u IS NULL) OR (rack_id IS NOT NULL AND posicion_rack_u >= 1 AND unidades_rack >= 1))
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE dispositivos ADD CONSTRAINT dispositivos_rack_sin_superposicion EXCLUDE USING gist (rack_id WITH =, int4range(posicion_rack_u, posicion_rack_u + unidades_rack) WITH &&) WHERE (rack_id IS NOT NULL)
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE INDEX dispositivos_ambiente ON dispositivos (ambiente_id)
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE INDEX dispositivos_atributos ON dispositivos USING gin (atributos)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos');
    }
};
