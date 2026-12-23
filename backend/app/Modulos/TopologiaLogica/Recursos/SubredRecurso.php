<?php

namespace App\Modulos\TopologiaLogica\Recursos;

use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Servicios\Ipv4;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subred */
class SubredRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        $cidr = Ipv4::cidr($this->red);
        $total = Ipv4::cantidadAsignable($cidr);
        $enDhcp = $this->rangos->sum(fn ($r) => Ipv4::aEntero($r->ip_fin) - Ipv4::aEntero($r->ip_inicio) + 1);
        $usadas = $this->usadas_count ?? 0;

        return [
            'id' => $this->id,
            'red' => $this->red,
            'mascara' => Ipv4::aTexto($cidr['prefijo'] === 0 ? 0 : (0xFFFFFFFF << (32 - $cidr['prefijo'])) & 0xFFFFFFFF),
            'puerta_enlace' => $this->puerta_enlace,
            'descripcion' => $this->descripcion,
            'dominio' => ['id' => $this->dominio->id, 'nombre' => $this->dominio->nombre],
            'vlan' => $this->vlan ? ['id' => $this->vlan->id, 'numero' => $this->vlan->numero, 'nombre' => $this->vlan->nombre] : null,
            'rangos' => $this->rangos->map(fn ($r) => [
                'id' => $r->id,
                'ip_inicio' => $r->ip_inicio,
                'ip_fin' => $r->ip_fin,
                'servidor' => $r->servidor ? ['id' => $r->servidor->id, 'nombre' => $r->servidor->nombre] : null,
            ])->values(),
            // Direcciones: asignables, fijas usadas (estáticas y reservadas), dinámicas y libres fuera del DHCP.
            'uso' => [
                'total' => $total,
                'usadas' => $usadas,
                'dinamicas' => $this->dinamicas_count ?? 0,
                'en_dhcp' => $enDhcp,
                'libres' => max(0, $total - $enDhcp - $usadas - ($this->puerta_enlace ? 1 : 0)),
            ],
        ];
    }
}
