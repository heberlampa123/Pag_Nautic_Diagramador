<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permiso consultas.institucion (matriz 8.3: los técnicos consultan toda la institución,
 * el rol Consulta solo su ámbito). En una base nueva lo crea el PermisosSeeder.
 */
return new class extends Migration
{
    private const ROLES = ['Administrador del sistema', 'Técnico de redes', 'Técnico de soporte'];

    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;
        }

        $permisoId = DB::table('permisos')->where('codigo', 'consultas.institucion')->value('id')
            ?? DB::table('permisos')->insertGetId([
                'codigo' => 'consultas.institucion',
                'nombre' => 'Consultar toda la institución, sin importar el ámbito',
                'modulo' => 'Consultas',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach (DB::table('roles')->whereIn('nombre', self::ROLES)->pluck('id') as $rolId) {
            DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rolId, 'permiso_id' => $permisoId]);
        }
    }

    public function down(): void
    {
        DB::table('permisos')->where('codigo', 'consultas.institucion')->delete();
    }
};
