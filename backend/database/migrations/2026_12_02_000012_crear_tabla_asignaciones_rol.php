<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla asignaciones_rol (Seguridad): Rol de un usuario en un ámbito (RF-02, RN-13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asignaciones_rol', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('roles');
            $table->enum('ambito_tipo', ['institucion', 'sede', 'edificio', 'piso', 'ambiente']);
            $table->bigInteger('ambito_id')->nullable();
            $table->timestamps();
            $table->unique(['usuario_id', 'rol_id', 'ambito_tipo', 'ambito_id']);
        });
        // C-04: ámbito institución sin ambito_id y sin asignaciones repetidas
        DB::unprepared(<<<'SQL'
            ALTER TABLE asignaciones_rol ADD CONSTRAINT asignaciones_rol_ambito_coherente CHECK ((ambito_tipo = 'institucion') = (ambito_id IS NULL))
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX asignaciones_rol_institucion_unica ON asignaciones_rol (usuario_id, rol_id) WHERE ambito_tipo = 'institucion'
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asignaciones_rol');
    }
};
