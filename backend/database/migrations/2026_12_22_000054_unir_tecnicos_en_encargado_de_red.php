<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Técnico de redes» y «Técnico de soporte» pasan a ser un solo rol, «Encargado de red» (decisión del 22/12/2026).
 * Cada usuario conserva su cuenta y su ámbito. En una instalación nueva no hay roles todavía: los crea PermisosSeeder.
 */
return new class extends Migration
{
    private const NUEVO = 'Encargado de red';

    private const DESCRIPCION = 'Ubica y mueve dispositivos, registra mantenimientos, cablea, configura la red y gestiona los planos en su ámbito.';

    public function up(): void
    {
        $redes = DB::table('roles')->where('nombre', 'Técnico de redes')->value('id');
        $soporte = DB::table('roles')->where('nombre', 'Técnico de soporte')->value('id');
        if (! $redes || ! $soporte) {
            return;
        }

        // Suma de permisos de ambos: nadie pierde lo que ya podía hacer.
        foreach (DB::table('rol_permiso')->where('rol_id', $soporte)->pluck('permiso_id') as $permiso) {
            DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $redes, 'permiso_id' => $permiso]);
        }

        foreach (DB::table('asignaciones_rol')->where('rol_id', $soporte)->get() as $a) {
            $repetida = DB::table('asignaciones_rol')->where('rol_id', $redes)->where('usuario_id', $a->usuario_id)
                ->where('ambito_tipo', $a->ambito_tipo)->where('ambito_id', $a->ambito_id)->exists();
            $fila = DB::table('asignaciones_rol')->where('id', $a->id);
            $repetida ? $fila->delete() : $fila->update(['rol_id' => $redes, 'updated_at' => now()]);
        }

        DB::table('roles')->where('id', $soporte)->delete();
        DB::table('roles')->where('id', $redes)->update(['nombre' => self::NUEVO, 'descripcion' => self::DESCRIPCION, 'updated_at' => now()]);
    }

    /** Devuelve los dos roles; quién era de soporte ya no se sabe, y todos quedan como técnicos de redes. */
    public function down(): void
    {
        if (! DB::table('roles')->where('nombre', self::NUEVO)->update(['nombre' => 'Técnico de redes'])) {
            return;
        }
        $soporte = DB::table('roles')->insertGetId([
            'nombre' => 'Técnico de soporte', 'descripcion' => 'Mueve y ubica dispositivos y registra mantenimientos en su ámbito.',
            'es_sistema' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (DB::table('permisos')->whereIn('codigo', ['dispositivos.operar', 'consultas.ver', 'consultas.institucion'])->pluck('id') as $permiso) {
            DB::table('rol_permiso')->insert(['rol_id' => $soporte, 'permiso_id' => $permiso]);
        }
    }
};
