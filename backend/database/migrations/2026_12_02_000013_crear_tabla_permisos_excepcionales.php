<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla permisos_excepcionales (Seguridad): Permisos temporales otorgados por un administrador (RF-31, RN-14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permisos_excepcionales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('permisos');
            $table->enum('ambito_tipo', ['institucion', 'sede', 'edificio', 'piso', 'ambiente']);
            $table->bigInteger('ambito_id')->nullable();
            $table->timestamp('inicia_en');
            $table->timestamp('finaliza_en');
            $table->text('motivo');
            $table->foreignId('otorgado_por')->constrained('usuarios');
            $table->timestamp('revocado_en')->nullable();
            $table->foreignId('revocado_por')->nullable()->constrained('usuarios');
            $table->text('motivo_revocacion')->nullable();
            $table->timestamps();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE permisos_excepcionales ADD CONSTRAINT permisos_excepcionales_vigencia CHECK (finaliza_en > inicia_en AND finaliza_en <= inicia_en + INTERVAL '30 days')
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE permisos_excepcionales ADD CONSTRAINT permisos_excepcionales_no_a_si_mismo CHECK (usuario_id <> otorgado_por)
            SQL);
        // C-04
        DB::unprepared(<<<'SQL'
            ALTER TABLE permisos_excepcionales ADD CONSTRAINT permisos_excepcionales_ambito_coherente CHECK ((ambito_tipo = 'institucion') = (ambito_id IS NULL))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('permisos_excepcionales');
    }
};
