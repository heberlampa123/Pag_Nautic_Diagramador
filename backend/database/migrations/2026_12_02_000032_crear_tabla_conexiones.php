<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla conexiones (Topología física): Cables entre dos interfaces físicas, vigentes e históricos (RF-18, RN-31).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conexiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tipo_cable_id')->constrained('tipos_cable');
            $table->foreignId('categoria_cable_id')->nullable();
            $table->enum('tramo', ['horizontal', 'troncal', 'parcheo'])->nullable();
            $table->string('etiqueta', 50)->nullable();
            $table->decimal('longitud_m', 8, 2)->nullable();
            $table->boolean('es_cruzado')->nullable();
            $table->timestamp('inicio_en')->useCurrent();
            $table->timestamp('fin_en')->nullable();
            $table->text('motivo_fin')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            // C-02: la categoría pertenece al tipo de cable (si no hay categoría, no se verifica)
            $table->foreign(['categoria_cable_id', 'tipo_cable_id'], 'conexiones_categoria_del_tipo')
                ->references(['id', 'tipo_cable_id'])->on('categorias_cable');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conexiones');
    }
};
