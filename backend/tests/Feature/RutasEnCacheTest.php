<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** En producción las rutas van en caché: los archivos de rutas no se ejecutan. */
class RutasEnCacheTest extends TestCase
{
    public function test_los_archivos_de_rutas_no_enlazan_modelos(): void
    {
        $archivos = [...File::glob(app_path('Modulos/*/rutas.php')), ...File::glob(base_path('routes/*.php'))];
        $this->assertNotEmpty($archivos);
        foreach ($archivos as $archivo) {
            $this->assertDoesNotMatchRegularExpression('/Route::(model|bind)\(/', File::get($archivo), "Va en AppServiceProvider: {$archivo}");
        }
    }

    public function test_todo_parametro_de_ruta_esta_declarado_o_enlazado(): void
    {
        foreach (Route::getRoutes() as $ruta) {
            if (! str_starts_with($ruta->uri(), 'api/')) {
                continue;
            }
            $declarados = array_map(fn ($p) => $p->getName(), $ruta->signatureParameters());
            foreach ($ruta->parameterNames() as $nombre) {
                $this->assertTrue(
                    in_array($nombre, $declarados, true) || in_array(Str::camel($nombre), $declarados, true) || Route::getBindingCallback($nombre) !== null,
                    "{$ruta->uri()}: {$nombre} llegaría como texto.",
                );
            }
        }
    }
}
