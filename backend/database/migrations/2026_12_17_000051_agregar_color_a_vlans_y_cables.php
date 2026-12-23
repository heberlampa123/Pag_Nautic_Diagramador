<?php

use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Color de cada VLAN (pinta los cables que la llevan) y color real del cable, si se anota. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vlans', fn (Blueprint $table) => $table->char('color', 7)->nullable());
        foreach (DB::table('vlans')->orderBy('numero')->get(['id', 'dominio_direccionamiento_id'])->groupBy('dominio_direccionamiento_id') as $vlans) {
            foreach ($vlans->values() as $i => $v) {
                DB::table('vlans')->where('id', $v->id)->update(['color' => Vlan::PALETA[$i % count(Vlan::PALETA)]]);
            }
        }
        Schema::table('vlans', fn (Blueprint $table) => $table->char('color', 7)->nullable(false)->change());
        Schema::table('conexiones', fn (Blueprint $table) => $table->char('color', 7)->nullable());
    }

    public function down(): void
    {
        Schema::table('conexiones', fn (Blueprint $table) => $table->dropColumn('color'));
        Schema::table('vlans', fn (Blueprint $table) => $table->dropColumn('color'));
    }
};
