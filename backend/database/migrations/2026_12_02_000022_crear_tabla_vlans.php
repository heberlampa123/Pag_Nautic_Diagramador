<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla vlans (Topología lógica): VLAN de cada dominio (RF-22, RN-48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vlans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dominio_direccionamiento_id')->constrained('dominios_direccionamiento');
            $table->smallInteger('numero');
            $table->string('nombre', 100);
            $table->timestamps();
            $table->unique(['dominio_direccionamiento_id', 'numero']);
            $table->unique(['id', 'dominio_direccionamiento_id']); // C-03
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE vlans ADD CONSTRAINT vlans_numero_valido CHECK (numero BETWEEN 1 AND 4094)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('vlans');
    }
};
