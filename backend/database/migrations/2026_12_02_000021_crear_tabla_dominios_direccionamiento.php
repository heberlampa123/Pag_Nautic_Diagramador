<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla dominios_direccionamiento (Topología lógica): Espacios de direcciones independientes (RF-51).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dominios_direccionamiento', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->boolean('por_defecto')->default(false);
            $table->timestamps();
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX dominios_un_por_defecto ON dominios_direccionamiento (por_defecto) WHERE por_defecto
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dominios_direccionamiento');
    }
};
