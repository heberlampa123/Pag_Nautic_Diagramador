<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Solo el administrador registra, importa y reemplaza equipos; el técnico de redes los ubica,
 * mueve, cablea y configura (decisión del 03/12/2026).
 */
return new class extends Migration
{
    private const QUITAR = ['dispositivos.gestionar', 'importacion.ejecutar', 'dispositivos.reemplazar', 'modelos.crear'];

    public function up(): void
    {
        DB::table('rol_permiso')
            ->whereIn('rol_id', DB::table('roles')->where('nombre', 'Técnico de redes')->select('id'))
            ->whereIn('permiso_id', DB::table('permisos')->whereIn('codigo', self::QUITAR)->select('id'))
            ->delete();
    }

    public function down(): void
    {
        $rol = DB::table('roles')->where('nombre', 'Técnico de redes')->value('id');
        if ($rol) {
            foreach (DB::table('permisos')->whereIn('codigo', self::QUITAR)->pluck('id') as $permiso) {
                DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rol, 'permiso_id' => $permiso]);
            }
        }
    }
};
