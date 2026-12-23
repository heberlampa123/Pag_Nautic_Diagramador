<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reserva de una IP para un equipo que todavía no está: una asignación sin puerto y con su motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asignaciones_ip', function (Blueprint $table) {
            $table->foreignId('interfaz_id')->nullable()->change();
            $table->string('motivo', 150)->nullable();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE asignaciones_ip ADD CONSTRAINT asignaciones_ip_reserva_con_motivo
                CHECK ((interfaz_id IS NULL) = (motivo IS NOT NULL) AND (interfaz_id IS NOT NULL OR modo = 'reservada'));
            DROP INDEX asignaciones_ip_sin_duplicados;
            CREATE UNIQUE INDEX asignaciones_ip_sin_duplicados ON asignaciones_ip (dominio_direccionamiento_id, direccion)
                WHERE direccion IS NOT NULL AND interfaz_id IS NOT NULL;
            CREATE UNIQUE INDEX asignaciones_ip_reservas_sin_duplicados ON asignaciones_ip (dominio_direccionamiento_id, direccion)
                WHERE interfaz_id IS NULL;
            SQL);
    }

    public function down(): void
    {
        DB::table('asignaciones_ip')->whereNull('interfaz_id')->delete();
        DB::unprepared(<<<'SQL'
            DROP INDEX asignaciones_ip_reservas_sin_duplicados;
            DROP INDEX asignaciones_ip_sin_duplicados;
            CREATE UNIQUE INDEX asignaciones_ip_sin_duplicados ON asignaciones_ip (dominio_direccionamiento_id, direccion) WHERE direccion IS NOT NULL;
            ALTER TABLE asignaciones_ip DROP CONSTRAINT asignaciones_ip_reserva_con_motivo;
            SQL);
        Schema::table('asignaciones_ip', function (Blueprint $table) {
            $table->dropColumn('motivo');
            $table->foreignId('interfaz_id')->nullable(false)->change();
        });
    }
};
