<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla diagramas (Topología física): Disposición guardada de cada diagrama físico o lógico (RF-20, RF-25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diagramas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ambiente_id')->constrained('ambientes')->cascadeOnDelete();
            $table->enum('tipo', ['fisico', 'logico']);
            $table->jsonb('disposicion')->default(DB::raw("'{}'::jsonb"));
            $table->bigInteger('version_bloqueo')->default(0);
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            $table->unique(['ambiente_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagramas');
    }
};
