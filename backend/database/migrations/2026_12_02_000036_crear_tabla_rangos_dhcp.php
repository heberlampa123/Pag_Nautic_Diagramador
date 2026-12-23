<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla rangos_dhcp (Topología lógica): Rangos DHCP por subred (RF-52, RN-47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rangos_dhcp', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subred_id')->constrained('subredes')->cascadeOnDelete();
            $table->ipAddress('ip_inicio');
            $table->ipAddress('ip_fin');
            $table->foreignId('servidor_dispositivo_id')->nullable()->constrained('dispositivos')->nullOnDelete();
            $table->timestamps();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE rangos_dhcp ADD CONSTRAINT rangos_dhcp_orden CHECK (ip_inicio <= ip_fin)
            SQL);
        // C-06: el rango DHCP está dentro de su subred
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_rango_en_subred() RETURNS trigger AS $$
            BEGIN
              IF NOT EXISTS (SELECT 1 FROM subredes s WHERE s.id = NEW.subred_id AND NEW.ip_inicio << s.red AND NEW.ip_fin << s.red) THEN
                RAISE EXCEPTION 'El rango DHCP % - % no pertenece a la subred indicada', NEW.ip_inicio, NEW.ip_fin USING ERRCODE = 'check_violation';
              END IF;
              RETURN NEW;
            END; $$ LANGUAGE plpgsql
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER tg_rango_en_subred BEFORE INSERT OR UPDATE ON rangos_dhcp FOR EACH ROW EXECUTE FUNCTION fn_rango_en_subred()
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rangos_dhcp');
        DB::unprepared('DROP FUNCTION IF EXISTS fn_rango_en_subred()');
    }
};
