<?php

namespace App\Modulos\TopologiaLogica\Recursos;

use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Interfaz física o lógica con su configuración de red: VLAN, modo de puerto y direcciones IP.
 *
 * @mixin Interfaz
 */
class InterfazRedRecurso extends JsonResource
{
    public static function vlan(?Vlan $v): ?array
    {
        return $v ? ['id' => $v->id, 'numero' => $v->numero, 'nombre' => $v->nombre, 'color' => $v->color] : null;
    }

    public function toArray(Request $request): array
    {
        $corta = fn (?Interfaz $i) => $i ? ['id' => $i->id, 'nombre' => $i->nombre] : null;

        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'clase' => $this->clase,
            'medio' => $this->medio,
            'tipo_logico' => $this->tipo_logico,
            'posicion' => $this->posicion,
            'habilitada' => $this->habilitada,
            'es_gestion' => $this->es_gestion,
            'admite_vlan' => $this->admiteVlan(),
            'padre' => $corta($this->padre),
            'agregacion' => $corta($this->agregacion),
            'miembros' => $this->tipo_logico === 'agregacion' ? $this->miembros->map($corta)->values() : [],
            'vlan' => self::vlan($this->vlan),
            'modo_puerto' => $this->modo_puerto,
            'vlan_acceso' => self::vlan($this->vlanAcceso),
            'vlan_nativa' => self::vlan($this->vlanNativa),
            'vlans_permitidas' => $this->vlansPermitidas->map(fn (Vlan $v) => self::vlan($v))->values(),
            'ips' => $this->asignaciones->map(fn (AsignacionIp $a) => [
                'id' => $a->id,
                'direccion' => $a->direccion,
                'modo' => $a->modo,
                'subred' => [
                    'id' => $a->subred->id,
                    'red' => $a->subred->red,
                    'puerta_enlace' => $a->subred->puerta_enlace,
                    'vlan' => self::vlan($a->subred->vlan),
                ],
            ])->values(),
        ];
    }
}
