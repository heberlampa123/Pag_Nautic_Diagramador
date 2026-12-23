<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla auditorias (Seguridad): Registro inalterable de cambios e inicios de sesión (RNF-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('evento', 50);
            $table->string('auditable_tipo', 100)->nullable();
            $table->bigInteger('auditable_id')->nullable();
            $table->jsonb('valores_anteriores')->nullable();
            $table->jsonb('valores_nuevos')->nullable();
            $table->ipAddress('direccion_ip')->nullable();
            $table->text('agente_usuario')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        DB::unprepared(<<<'SQL'
            CREATE INDEX auditorias_auditable ON auditorias (auditable_tipo, auditable_id)
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE RULE auditorias_sin_update AS ON UPDATE TO auditorias DO INSTEAD NOTHING
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE RULE auditorias_sin_delete AS ON DELETE TO auditorias DO INSTEAD NOTHING
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
    }
};
