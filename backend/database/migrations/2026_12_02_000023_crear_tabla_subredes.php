<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla subredes (Topología lógica): Subredes IPv4 (RF-22, RN-09, RN-35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subredes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dominio_direccionamiento_id')->constrained('dominios_direccionamiento');
            $table->foreignId('vlan_id')->nullable();
            $table->ipAddress('puerta_enlace')->nullable();
            $table->string('descripcion', 255)->nullable();
            $table->timestamps();
            // C-03: la VLAN de la subred es del mismo dominio de direccionamiento
            $table->foreign(['vlan_id', 'dominio_direccionamiento_id'], 'subredes_vlan_del_dominio')
                ->references(['id', 'dominio_direccionamiento_id'])->on('vlans');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE subredes ADD COLUMN red CIDR NOT NULL
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS btree_gist
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE subredes ADD CONSTRAINT subredes_sin_superposicion EXCLUDE USING gist (dominio_direccionamiento_id WITH =, red inet_ops WITH &&)
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE subredes ADD CONSTRAINT subredes_puerta_en_red CHECK (puerta_enlace IS NULL OR puerta_enlace << red)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subredes');
    }
};
