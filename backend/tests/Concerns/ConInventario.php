<?php

namespace Tests\Concerns;

use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\DominiosSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiposAmbienteSeeder;
use Database\Seeders\TiposCableSeeder;

/**
 * Datos de inventario para las pruebas: roles, ambientes, modelos y dispositivos registrados por la API.
 */
trait ConInventario
{
    protected function sembrarInventario(): void
    {
        $this->seed([PermisosSeeder::class, TiposAmbienteSeeder::class, CatalogoSeeder::class, TiposCableSeeder::class, DominiosSeeder::class]);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    protected function conRol(string $rol, string $ambito = 'institucion', ?int $id = null): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create([
            'rol_id' => $this->rolId($rol), 'ambito_tipo' => $ambito, 'ambito_id' => $id,
        ]);

        return $usuario;
    }

    /** Usuario con un rol de registro de equipos en un ámbito acotado (en la institución solo el administrador registra). */
    protected function conRegistro(string $ambito, ?int $id): Usuario
    {
        $rol = Rol::firstOrCreate(['nombre' => 'Registro de equipos (prueba)'], ['descripcion' => 'Prueba', 'es_sistema' => false]);
        $rol->permisos()->sync(Permiso::whereIn('codigo', [
            'dispositivos.gestionar', 'importacion.ejecutar', 'modelos.crear', 'infraestructura.gestionar', 'consultas.ver',
        ])->pluck('id'));
        $usuario = Usuario::factory()->create();
        $usuario->asignacionesRol()->create(['rol_id' => $rol->id, 'ambito_tipo' => $ambito, 'ambito_id' => $id]);

        return $usuario;
    }

    protected function ambiente(string $nombre, int $nivel): Ambiente
    {
        $servicio = app(ServicioInfraestructura::class);
        $edificio = Edificio::first()
            ?? $servicio->crearEdificio($servicio->crearSede(['nombre' => 'Central', 'codigo' => 'CEN']), ['nombre' => 'Edificio B', 'codigo' => 'B']);

        return $servicio->crearPiso($edificio, ['nombre' => "Piso {$nivel}", 'nivel' => $nivel])->ambientes()->create([
            'nombre' => $nombre, 'tipo_ambiente_id' => TipoAmbiente::where('nombre', 'Oficina')->value('id'),
        ]);
    }

    /** @param  list<array{0: string, 1: string}>  $puertos  [nombre, medio] */
    protected function modeloDe(string $tipo, string $marca, string $nombre, array $puertos = [['P1', 'cobre'], ['P2', 'fibra']], ?int $unidades = null): ModeloDispositivo
    {
        $tipo = TipoDispositivo::where('nombre', $tipo)->firstOrFail();
        $modelo = ModeloDispositivo::create([
            'tipo_dispositivo_id' => $tipo->id, 'fabricante_id' => Fabricante::firstOrCreate(['nombre' => $marca])->id,
            'nombre' => $nombre, 'unidades_rack' => $unidades,
        ]);
        foreach ($puertos as $i => [$puerto, $medio]) {
            $modelo->puertos()->create(['nombre' => $puerto, 'posicion' => $i + 1, 'medio' => $medio, 'tiene_caras' => $tipo->es_pasivo]);
        }

        return $modelo;
    }

    protected function custodio(string $nombre = 'Ana Quispe', bool $activo = true): Custodio
    {
        $custodio = Custodio::create([
            'unidad_organizacional_id' => UnidadOrganizacional::firstOrCreate(['nombre' => 'UTIC'])->id, 'nombre_completo' => $nombre,
        ]);
        $custodio->forceFill(['activo' => $activo])->save();

        return $custodio;
    }

    private ?Usuario $administradorInventario = null;

    protected function registrarEn(Ambiente $ambiente, ModeloDispositivo $modelo, array $cambios = []): Dispositivo
    {
        static $n = 0;
        // Solo el administrador registra equipos: se registra como él y se vuelve al usuario de la prueba.
        $anterior = auth()->user();
        $this->actingAs($this->administradorInventario ??= $this->conRol('Administrador del sistema'));
        $id = $this->postJson('/api/dispositivos', array_merge([
            'modelo_dispositivo_id' => $modelo->id,
            'ambiente_id' => $ambiente->id,
            'estado' => 'en_uso',
            'nombre' => 'DISP-'.++$n,
        ], $cambios))->assertCreated()->json('data.id');
        if ($anterior) {
            $this->actingAs($anterior);
        }

        return Dispositivo::findOrFail($id);
    }
}
