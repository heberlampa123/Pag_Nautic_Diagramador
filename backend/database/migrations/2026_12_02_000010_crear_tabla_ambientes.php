<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla ambientes (Infraestructura): Espacios de cada piso; incluye el ambiente automático Áreas comunes (RN-40).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ambientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piso_id')->constrained('pisos');
            $table->foreignId('tipo_ambiente_id')->constrained('tipos_ambiente');
            $table->foreignId('unidad_organizacional_id')->nullable()->constrained('unidades_organizacionales')->nullOnDelete();
            $table->string('nombre', 150);
            $table->string('codigo', 30)->nullable();
            $table->boolean('es_area_comun')->default(false);
            $table->boolean('es_tecnico_principal')->default(false);
            $table->bigInteger('plano_x')->nullable();
            $table->bigInteger('plano_y')->nullable();
            $table->bigInteger('plano_ancho')->nullable();
            $table->bigInteger('plano_alto')->nullable();
            $table->timestamp('dado_de_baja_en')->nullable();
            $table->timestamps();
            $table->unique(['piso_id', 'nombre']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX ambientes_un_area_comun_por_piso ON ambientes (piso_id) WHERE es_area_comun
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ambientes');
    }
};
