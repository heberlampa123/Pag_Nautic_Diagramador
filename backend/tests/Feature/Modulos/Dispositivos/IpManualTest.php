<?php

namespace Tests\Feature\Modulos\Dispositivos;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConInventario;
use Tests\TestCase;

class IpManualTest extends TestCase
{
    use ConInventario;
    use RefreshDatabase;

    private Ambiente $aula;

    private Dispositivo $pc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarInventario();
        $this->actingAs($this->conRol('Administrador del sistema'));
        $this->aula = $this->ambiente('Aula 1', 1);
        $this->pc = $this->registrarEn($this->aula, $this->modeloDe('PC de escritorio', 'HP', 'ProDesk', []), ['nombre' => 'PC-01']);
    }

    private function poner(Dispositivo $d, ?string $ip)
    {
        return $this->putJson("/api/topologia/dispositivos/{$d->id}/ip", ['modo' => $ip ? 'estatica' : 'dhcp', 'ip' => $ip]);
    }

    public function test_pone_cambia_y_quita_la_ip_y_la_muestra_en_la_topologia(): void
    {
        $this->poner($this->pc, '192.168.10.25')->assertOk()
            ->assertJsonPath('data.configuracion.ip', '192.168.10.25')
            ->assertJsonPath('data.puede_configurar', true);
        $this->getJson("/api/topologia/pisos/{$this->aula->piso_id}/fisico")->assertOk()
            ->assertJsonFragment(['nombre' => 'PC-01', 'ip' => '192.168.10.25']);

        $this->poner($this->pc, null)->assertOk()->assertJsonPath('data.configuracion.ip', null);
        $this->assertNull($this->pc->fresh()->direccion_ip);
    }

    public function test_rechaza_una_ip_invalida(): void
    {
        $this->poner($this->pc, '192.168.10.300')->assertUnprocessable()->assertJsonValidationErrors('ip');
    }

    public function test_solo_quien_gestiona_direccionamiento_en_su_ambito(): void
    {
        $this->actingAs($this->conRol(self::OPERADOR));
        $this->poner($this->pc, '10.0.0.5')->assertForbidden();

        $this->actingAs($this->conRol('Encargado de red'));
        $this->poner($this->pc, '10.0.0.5')->assertOk();
    }
}
