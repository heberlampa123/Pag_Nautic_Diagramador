<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla asignaciones_ip (Topología lógica): Direcciones IPv4 de las interfaces (RF-39, RN-08, RN-30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asignaciones_ip', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interfaz_id')->constrained('interfaces')->cascadeOnDelete();
            $table->foreignId('subred_id')->constrained('subredes');
            $table->foreignId('dominio_direccionamiento_id')->constrained('dominios_direccionamiento');
            $table->ipAddress('direccion')->nullable();
            $table->enum('modo', ['estatica', 'reservada', 'dinamica']);
            $table->timestamps();
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX asignaciones_ip_sin_duplicados ON asignaciones_ip (dominio_direccionamiento_id, direccion) WHERE direccion IS NOT NULL
            SQL);
        DB::unprepared(<<<'SQL'
            ALTER TABLE asignaciones_ip ADD CONSTRAINT asignaciones_ip_direccion_segun_modo CHECK ((modo = 'dinamica' AND direccion IS NULL) OR (modo <> 'dinamica' AND direccion IS NOT NULL))
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_ip_en_subred() RETURNS trigger AS $$
            BEGIN
              IF NEW.direccion IS NOT NULL AND NOT EXISTS (SELECT 1 FROM subredes s WHERE s.id = NEW.subred_id AND NEW.direccion << s.red) THEN
                RAISE EXCEPTION 'La IP % no pertenece a la subred indicada (RN-08)', NEW.direccion USING ERRCODE = 'check_violation';
              END IF;
              SELECT s.dominio_direccionamiento_id INTO NEW.dominio_direccionamiento_id FROM subredes s WHERE s.id = NEW.subred_id;
              RETURN NEW;
            END; $$ LANGUAGE plpgsql
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER tg_ip_en_subred BEFORE INSERT OR UPDATE ON asignaciones_ip FOR EACH ROW EXECUTE FUNCTION fn_ip_en_subred()
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asignaciones_ip');
        DB::unprepared('DROP FUNCTION IF EXISTS fn_ip_en_subred()');
    }
};
