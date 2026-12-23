<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Control de edición simultánea del plano de cada piso (RN-34).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pisos', function (Blueprint $table) {
            $table->bigInteger('plano_version')->default(0)->after('plano_fondo_ruta');
        });
    }

    public function down(): void
    {
        Schema::table('pisos', function (Blueprint $table) {
            $table->dropColumn('plano_version');
        });
    }
};
