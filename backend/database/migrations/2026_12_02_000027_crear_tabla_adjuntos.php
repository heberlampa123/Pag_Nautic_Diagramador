<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla adjuntos (Inventario): Fotos y documentos de dispositivos o mantenimientos (RF-49).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adjuntos', function (Blueprint $table) {
            $table->id();
            $table->string('adjuntable_tipo', 100);
            $table->bigInteger('adjuntable_id');
            $table->string('ruta', 255);
            $table->string('nombre_original', 255);
            $table->string('tipo_mime', 100);
            $table->bigInteger('tamano_bytes');
            $table->foreignId('subido_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE adjuntos ADD CONSTRAINT adjuntos_tamano CHECK (tamano_bytes <= 5242880)
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE INDEX adjuntos_dueno ON adjuntos (adjuntable_tipo, adjuntable_id)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('adjuntos');
    }
};
