<?php

namespace App\Modulos\TopologiaLogica\Servicios;

use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Red de cada VLAN en un router: puerta de enlace y DHCP propios. Las redes de un mismo router no se superponen. */
class ServicioRedesVlan
{
    public function __construct(private ServicioRedIp $red) {}

    /** @param  array{ip_lan: string, prefijo_lan: int, dhcp_activo: bool, dhcp_inicio?: ?string, dhcp_fin?: ?string, dns?: ?string}  $datos */
    public function guardar(Dispositivo $router, Vlan $vlan, array $datos): RedVlan
    {
        $this->exigirConfigurado($router);
        if ($vlan->numero === Capa2::PREDETERMINADA) {
            throw ValidationException::withMessages(['vlan' => 'La VLAN 1 usa la red local del router.']);
        }
        $otra = RedVlan::where('dispositivo_id', $router->id)->where('vlan_id', '!=', $vlan->id)
            ->whereHas('vlan', fn ($q) => $q->where('numero', $vlan->numero))->exists();
        if ($otra) {
            throw ValidationException::withMessages(['vlan' => "{$router->nombre} ya tiene una red para la VLAN {$vlan->numero} de otro dominio."]);
        }
        self::validarRed($datos);
        $this->sinSuperponer($router, $datos, $vlan->id);

        return DB::transaction(function () use ($router, $vlan, $datos) {
            $this->exigirLibre($router, $datos['ip_lan'], $vlan->numero);
            $red = RedVlan::firstOrNew(['dispositivo_id' => $router->id, 'vlan_id' => $vlan->id]);
            $red->fill($datos)->save();

            return $red;
        });
    }

    /** Red local del router: la de los equipos sin VLAN. */
    public function guardarLocal(Dispositivo $router, array $datos): void
    {
        self::validarRed($datos);
        $this->sinSuperponer($router, $datos, null);
        DB::transaction(function () use ($router, $datos) {
            $this->exigirLibre($router, $datos['ip_lan']);
            ConfiguracionRouter::firstOrNew(['dispositivo_id' => $router->id])->forceFill(['dispositivo_id' => $router->id])->fill($datos)->save();
        });
    }

    private function exigirLibre(Dispositivo $router, string $ip, ?int $vlan = null): void
    {
        if ($nombre = $this->red->quienUsa($router, $ip, lan: true, vlan: $vlan)) {
            throw ValidationException::withMessages(['ip_lan' => "La IP {$ip} ya la usa {$nombre} en esta red. Escriba otra."]);
        }
        if ($reserva = AsignacionIp::reservaDe($ip)) {
            throw ValidationException::withMessages(['ip_lan' => "La IP {$ip} está reservada: {$reserva->motivo}. Escriba otra o quite la reserva en Redes IP."]);
        }
    }

    /** La red no se superpone con otra del mismo router. $vlan: la que se edita; null, la red local. */
    public function sinSuperponer(Dispositivo $router, array $datos, ?int $vlan): void
    {
        $cidr = Ipv4::cidr("{$datos['ip_lan']}/{$datos['prefijo_lan']}");
        $otras = RedVlan::with('vlan')->where('dispositivo_id', $router->id)->when($vlan, fn ($q) => $q->where('vlan_id', '!=', $vlan))->get()
            ->toBase()->map(fn (RedVlan $r) => [$r, "la red de la VLAN {$r->vlan->numero}"]);
        if ($vlan !== null) {
            $otras->push([ConfiguracionRouter::firstWhere('dispositivo_id', $router->id), 'la red local']);
        }
        foreach ($otras as [$r, $nombre]) {
            if ($r && self::chocan($cidr, Ipv4::cidr("{$r->ip_lan}/{$r->prefijo_lan}"))) {
                throw ValidationException::withMessages(['ip_lan' => "Se superpone con {$nombre} de {$router->nombre} ({$r->ip_lan}/{$r->prefijo_lan})."]);
            }
        }
    }

    /** IP del router asignable y rango DHCP dentro de su red. */
    public static function validarRed(array $datos): void
    {
        $red = Ipv4::cidr("{$datos['ip_lan']}/{$datos['prefijo_lan']}");
        if (! Ipv4::esAsignable($red, $red['ip'])) {
            throw ValidationException::withMessages(['ip_lan' => 'Esa es la dirección de red o de difusión: no se asigna a un equipo.']);
        }
        if (! ($datos['dhcp_inicio'] ?? null)) {
            return;
        }
        [$desde, $hasta] = Ipv4::asignables($red);
        $inicio = Ipv4::aEntero($datos['dhcp_inicio']);
        $fin = Ipv4::aEntero($datos['dhcp_fin'] ?? null);
        $texto = Ipv4::aTexto($red['red'])."/{$datos['prefijo_lan']}";
        if ($inicio < $desde || $inicio > $hasta) {
            throw ValidationException::withMessages(['dhcp_inicio' => "El rango debe estar dentro de la red LAN ({$texto})."]);
        }
        if ($fin < $desde || $fin > $hasta) {
            throw ValidationException::withMessages(['dhcp_fin' => "El rango debe estar dentro de la red LAN ({$texto})."]);
        }
        if ($inicio > $fin) {
            throw ValidationException::withMessages(['dhcp_fin' => 'El final del rango va después del inicio.']);
        }
    }

    /**
     * Red lista para la VLAN: la institucional que ya tenga registrada o, si no, la del número de la VLAN junto a la
     * red local del router (172.16.0.1 y VLAN 30 → 172.16.30.0/24). Nunca una que otro router ya use.
     *
     * @return array<string, mixed>
     */
    public function sugerir(Dispositivo $router, Vlan $vlan): array
    {
        $config = $this->exigirConfigurado($router);
        $usadas = ConfiguracionRouter::all()->toBase()->concat(RedVlan::all())
            ->map(fn (ConfiguracionRouter|RedVlan $c) => Ipv4::cidr("{$c->ip_lan}/{$c->prefijo_lan}"))->filter();
        $libre = fn (?array $cidr) => $cidr && ! $usadas->contains(fn (array $u) => self::chocan($cidr, $u));

        foreach ($vlan->subredes()->with('rangos')->orderBy('id')->get() as $s) {
            $cidr = Ipv4::cidr($s->red);
            if ($cidr && $cidr['prefijo'] >= 8 && $cidr['prefijo'] <= 30 && $libre($cidr)) {
                $rango = $s->rangos->first();

                return self::propuesta($cidr, Ipv4::aEntero($s->puerta_enlace) ?? $cidr['red'] + 1, $rango?->ip_inicio, $rango?->ip_fin, $config->dns);
            }
        }
        [$a, $b] = explode('.', $config->ip_lan);
        $candidatas = $vlan->numero <= 254 ? ["{$a}.{$b}.{$vlan->numero}.0/24", "192.168.{$vlan->numero}.0/24"] : [];
        foreach (range(1, 254) as $n) {
            $candidatas[] = "192.168.{$n}.0/24";
        }
        foreach (range(0, 254) as $n) {
            $candidatas[] = "10.{$n}.0.0/24";
        }
        $cidr = collect($candidatas)->map(fn (string $c) => Ipv4::cidr($c))->first($libre)
            ?? throw ValidationException::withMessages(['vlan' => 'No queda una red libre para sugerir: escríbala en el router.']);

        return self::propuesta($cidr, $cidr['red'] + 1, dns: $config->dns);
    }

    /** Valores para configurar una red en un router. @return array<string, mixed> */
    public static function propuesta(array $cidr, int $puerta, ?string $inicio = null, ?string $fin = null, ?string $dns = null): array
    {
        if ($inicio === null) {
            [$desde, $hasta] = Ipv4::asignables($cidr);
            $cien = $cidr['red'] + 100;
            // De .100 a .200 si caben; si no, las que siguen a la del router.
            [$primera, $ultima] = match (true) {
                $cidr['prefijo'] <= 24 && ($puerta < $cien || $puerta > $cien + 100) => [$cien, $cien + 100],
                $puerta === $hasta => [$desde, $hasta - 1],
                default => [$puerta + 1, $hasta],
            };
            [$inicio, $fin] = [Ipv4::aTexto($primera), Ipv4::aTexto($ultima)];
        }

        return [
            'ip_lan' => Ipv4::aTexto($puerta), 'prefijo_lan' => $cidr['prefijo'], 'dhcp_activo' => true,
            'dhcp_inicio' => $inicio, 'dhcp_fin' => $fin, 'dns' => $dns,
        ];
    }

    private function exigirConfigurado(Dispositivo $router): ConfiguracionRouter
    {
        return ConfiguracionRouter::firstWhere('dispositivo_id', $router->id)
            ?? throw ValidationException::withMessages(['vlan' => "Configure primero la red local de {$router->nombre}."]);
    }

    private static function chocan(?array $a, ?array $b): bool
    {
        return $a && $b && $a['red'] <= $b['difusion'] && $b['red'] <= $a['difusion'];
    }
}
