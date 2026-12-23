<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla mantenimientos (Inventario): Mantenimientos preventivos y correctivos (RF-15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mantenimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->enum('tipo', ['preventivo', 'correctivo']);
            $table->enum('tipo_ejecutor', ['interno', 'externo']);
            $table->string('proveedor', 150)->nullable();
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->text('descripcion');
            $table->text('resultado')->nullable();
            $table->foreignId('responsable_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
        });
        // C-05
        DB::unprepared(<<<'SQL'
            ALTER TABLE mantenimientos ADD CONSTRAINT mantenimientos_fechas CHECK (fecha_fin IS NULL OR fecha_fin >= fecha_inicio)
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE mantenimientos ADD CONSTRAINT mantenimientos_proveedor_externo CHECK (tipo_ejecutor = 'interno' OR proveedor IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mantenimientos');
    }
};
