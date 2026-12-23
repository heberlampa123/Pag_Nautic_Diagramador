<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla rol_permiso (Seguridad): Permisos que incluye cada rol.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rol_permiso', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('permisos')->cascadeOnDelete();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE rol_permiso ADD PRIMARY KEY (rol_id, permiso_id)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rol_permiso');
    }
};
