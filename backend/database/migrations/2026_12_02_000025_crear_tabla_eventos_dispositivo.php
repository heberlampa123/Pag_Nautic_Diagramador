<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla eventos_dispositivo (Inventario): Historial del ciclo de vida visible para el usuario (RF-14 a RF-17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eventos_dispositivo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispositivo_id')->constrained('dispositivos')->cascadeOnDelete();
            $table->enum('tipo_evento', ['alta', 'cambio_ubicacion', 'cambio_estado', 'cambio_custodio', 'mantenimiento', 'reemplazo', 'conexion', 'desconexion', 'fusion_modelo']);
            $table->foreignId('ambiente_origen_id')->nullable()->constrained('ambientes');
            $table->foreignId('ambiente_destino_id')->nullable()->constrained('ambientes');
            $table->string('estado_anterior', 30)->nullable();
            $table->string('estado_nuevo', 30)->nullable();
            $table->foreignId('custodio_anterior_id')->nullable()->constrained('custodios');
            $table->foreignId('custodio_nuevo_id')->nullable()->constrained('custodios');
            $table->text('motivo')->nullable();
            $table->jsonb('datos')->nullable();
            $table->foreignId('realizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('ocurrido_en')->useCurrent();
            $table->timestamps();
        });
        DB::unprepared(<<<'SQL'
            CREATE INDEX eventos_dispositivo_linea ON eventos_dispositivo (dispositivo_id, ocurrido_en)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_dispositivo');
    }
};
