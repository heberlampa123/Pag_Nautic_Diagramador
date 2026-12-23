<?php

namespace Tests\Feature\Modulos\Seguridad;

use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Migración 054: los dos roles de técnico pasan a ser «Encargado de red». */
class UnirTecnicosTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_los_roles_sin_perder_cuentas_ambitos_ni_permisos(): void
    {
        $this->seed(PermisosSeeder::class);
        $migracion = require database_path('migrations/2026_12_22_000054_unir_tecnicos_en_encargado_de_red.php');
        $migracion->down();
        [$redes, $soporte] = [Rol::where('nombre', 'Técnico de redes')->first(), Rol::where('nombre', 'Técnico de soporte')->first()];
        // El administrador le había dado un permiso más a soporte.
        $soporte->permisos()->attach(Permiso::where('codigo', 'auditoria.ver')->value('id'));

        [$a, $b, $c] = Usuario::factory()->count(3)->create();
        $a->asignacionesRol()->create(['rol_id' => $soporte->id, 'ambito_tipo' => 'edificio', 'ambito_id' => 7]);
        foreach ([$redes, $soporte] as $rol) {
            $b->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => 'institucion']);
            $c->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => 'sede', 'ambito_id' => 3]);
        }

        $migracion->up();

        $encargado = Rol::where('nombre', 'Encargado de red')->firstOrFail();
        $this->assertSame(0, Rol::where('nombre', 'like', 'Técnico%')->count());
        $this->assertEqualsCanonicalizing(
            [...PermisosSeeder::ROLES['Encargado de red'][1], 'auditoria.ver'],
            $encargado->permisos()->pluck('codigo')->all(),
        );
        foreach ([[$a, 'edificio', 7], [$b, 'institucion', null], [$c, 'sede', 3]] as [$usuario, $tipo, $id]) {
            $this->assertSame([[$encargado->id, $tipo, $id]], $usuario->asignacionesRol()->get()->map(fn ($x) => [$x->rol_id, $x->ambito_tipo, $x->ambito_id])->all());
        }

        $this->seed(PermisosSeeder::class);
        $this->assertSame(count(PermisosSeeder::ROLES), Rol::count());
    }
}
