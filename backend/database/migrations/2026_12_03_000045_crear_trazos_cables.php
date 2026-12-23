<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forma de los cables en la topología física (puntos de quiebre).
 * Solo presentación: se guarda por vista («piso:17», «ambiente:5») y por enlace dibujado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trazos_cables', function (Blueprint $table) {
            $table->id();
            $table->string('vista', 40);
            $table->string('enlace', 255);
            $table->json('puntos');
            $table->timestamps();
            $table->unique(['vista', 'enlace']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trazos_cables');
    }
};
