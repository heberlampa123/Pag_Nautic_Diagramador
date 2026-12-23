<?php

namespace Tests\Feature\Modulos\TopologiaLogica;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class DireccionesIpTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Dispositivo $pc;

    private Dispositivo $impresora;

    private Subred $subred;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Encargado de red'));
        $sala = $this->ambiente('Oficina', 1);
        $modelo = $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', [['eth0', 'cobre']]);
        $this->pc = $this->registrarEn($sala, $modelo, ['nombre' => 'PC-01']);
        $this->impresora = $this->registrarEn($sala, $modelo, ['nombre' => 'PC-02']);
        $this->subred = DominioDireccionamiento::where('por_defecto', true)->sole()->subredes()
            ->create(['red' => '192.168.10.0/24', 'puerta_enlace' => '192.168.10.1']);
    }

    private function asignar(Dispositivo $d, array $datos): TestResponse
    {
        $interfaz = $d->interfaces()->value('id');

        return $this->postJson("/api/direccionamiento/dispositivos/{$d->id}/interfaces/{$interfaz}/ips", $datos + ['subred_id' => $this->subred->id]);
    }

    private function ips(Dispositivo $d): array
    {
        return $this->getJson("/api/direccionamiento/dispositivos/{$d->id}")->json('data.interfaces.0.ips');
    }

    public function test_estatica_y_reservada_llevan_una_direccion_de_su_subred(): void
    {
        $this->asignar($this->pc, ['modo' => 'estatica', 'direccion' => '192.168.10.20'])->assertCreated();
        $this->assertSame(['192.168.10.20', 'estatica', '192.168.10.0/24'], [
            $this->ips($this->pc)[0]['direccion'], $this->ips($this->pc)[0]['modo'], $this->ips($this->pc)[0]['subred']['red'],
        ]);

        // RN-08
        $this->asignar($this->impresora, ['modo' => 'reservada', 'direccion' => '192.168.11.5'])
            ->assertJsonValidationErrors(['direccion' => 'La IP 192.168.11.5 no es una dirección asignable de 192.168.10.0/24.']);
        $this->asignar($this->impresora, ['modo' => 'estatica', 'direccion' => '192.168.10.255'])->assertJsonValidationErrors(['direccion']);
        $this->asignar($this->impresora, ['modo' => 'estatica'])->assertJsonValidationErrors(['direccion']);
        $this->asignar($this->impresora, ['modo' => 'fija', 'direccion' => '192.168.10.21'])->assertJsonValidationErrors(['modo']);
    }

    public function test_no_se_repite_en_el_dominio(): void
    {
        $this->asignar($this->pc, ['modo' => 'estatica', 'direccion' => '192.168.10.20'])->assertCreated();
        $this->asignar($this->impresora, ['modo' => 'reservada', 'direccion' => '192.168.10.20'])
            ->assertJsonValidationErrors(['direccion' => 'La IP 192.168.10.20 ya está asignada a PC-01 (eth0).']);

        // En otro dominio la misma dirección sí se usa (RF-51).
        $this->subred = DominioDireccionamiento::create(['nombre' => 'Subsede'])->subredes()->create(['red' => '192.168.10.0/24']);
        $this->asignar($this->impresora, ['modo' => 'estatica', 'direccion' => '192.168.10.20'])->assertCreated();
    }

    public function test_la_dinamica_se_guarda_sin_direccion_y_se_edita_y_elimina(): void
    {
        $this->asignar($this->pc, ['modo' => 'dinamica', 'direccion' => '192.168.10.50'])->assertCreated();
        $ip = $this->ips($this->pc)[0];
        $this->assertSame([null, 'dinamica'], [$ip['direccion'], $ip['modo']]);

        $url = "/api/direccionamiento/dispositivos/{$this->pc->id}/ips/{$ip['id']}";
        $this->putJson($url, ['subred_id' => $this->subred->id, 'modo' => 'reservada', 'direccion' => '192.168.10.60'])->assertOk();
        $this->assertSame('192.168.10.60', $this->ips($this->pc)[0]['direccion']);

        // La asignación es del equipo de la ruta.
        $this->deleteJson("/api/direccionamiento/dispositivos/{$this->impresora->id}/ips/{$ip['id']}")->assertNotFound();
        $this->deleteJson($url)->assertNoContent();
        $this->assertSame([], $this->ips($this->pc));
    }
}
