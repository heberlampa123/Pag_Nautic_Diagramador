<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipos «por ubicar»: se registran sin ambiente y toman ambiente, nombre (nomenclatura) y estado
 * al arrastrarlos a un ambiente en el diagramador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->foreignId('ambiente_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->foreignId('ambiente_id')->nullable(false)->change();
        });
    }
};
