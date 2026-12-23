<?php

namespace Tests\Feature\Modulos\Catalogo;

use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Seguridad\Modelos\Usuario;
use Database\Seeders\PuntosRedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lo que trae una instalación nueva (`db:seed`). */
class DatosInicialesTest extends TestCase
{
    use RefreshDatabase;

    public function test_una_instalacion_nueva_trae_cuentas_y_catalogos_sin_rosetas_ni_datos_ficticios(): void
    {
        $this->seed();
        $this->seed();

        $this->assertEqualsCanonicalizing(['admin', 'encargado', 'consulta', 'pasante'], Usuario::pluck('usuario')->all());
        $this->assertSame(1, TipoAmbiente::where('nombre', 'Aula')->count());
        $this->assertSame(['icono' => 'impresora', 'prefijo_nombre' => 'IMP'], TipoDispositivo::where('nombre', 'Impresora')->firstOrFail()->only('icono', 'prefijo_nombre'));
        $this->assertFalse(TipoDispositivo::where('icono', 'punto_red')->exists());
        $this->assertSame(0, Dispositivo::count());
    }

    public function test_la_auditoria_empieza_vacia_y_registra_desde_el_primer_cambio(): void
    {
        $this->seed();
        $this->assertSame(0, Auditoria::count());

        TipoAmbiente::firstWhere('nombre', 'Aula')->update(['nombre' => 'Aula común']);
        $this->assertSame(['actualizado'], Auditoria::pluck('evento')->all());

        // Repetirlo en un sistema en uso sí deja constancia de lo que agrega.
        $this->seed();
        $this->assertSame(1, Auditoria::where('auditable_tipo', 'tipo_ambiente')->where('evento', 'creado')->count());
    }

    public function test_los_modelos_iniciales_traen_los_puertos_de_su_ficha(): void
    {
        $this->seed();
        $puertos = ModeloDispositivo::with('puertos')->get()->mapWithKeys(fn (ModeloDispositivo $m) => [$m->nombre => $m->puertos->countBy('medio')->all()]);

        $this->assertCount(36, $puertos);
        $this->assertSame(['cobre' => 48, 'fibra' => 4], $puertos['Catalyst 2960X-48TS-L']);
        $this->assertSame(['cobre' => 2, 'fibra' => 1], $puertos['ISR 4331']);
        $this->assertSame(['cobre' => 5, 'inalambrico' => 1], $puertos['Archer C6']);
        $this->assertSame(['cobre' => 10], $puertos['FortiGate 60F']);
        $this->assertSame(['inalambrico' => 1], $puertos['EcoTank L3250']);
        $this->assertTrue(ModeloDispositivo::firstWhere('nombre', 'ODF 12 LC')->puertos->every('tiene_caras'));
        // Solo el almacenamiento externo queda sin modelos: varía con cada compra.
        $this->assertSame(['Unidad de almacenamiento'], TipoDispositivo::whereNotIn('id', ModeloDispositivo::select('tipo_dispositivo_id'))->pluck('nombre')->all());
    }

    public function test_los_puntos_de_red_se_activan_con_un_solo_comando(): void
    {
        $this->seed();
        $this->seed(PuntosRedSeeder::class);
        $this->seed(PuntosRedSeeder::class);

        $tipo = TipoDispositivo::where('icono', 'punto_red')->sole();
        $this->assertSame([1, 2], ModeloDispositivo::where('tipo_dispositivo_id', $tipo->id)->withCount('puertos')->orderBy('id')->pluck('puertos_count')->all());
        $this->assertContains('punto_red', array_column(app(ServicioNomenclatura::class)->convenciones(), 'objetivo'));
    }
}
