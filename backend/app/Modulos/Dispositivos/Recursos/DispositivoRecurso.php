<?php

namespace App\Modulos\Dispositivos\Recursos;

use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class DispositivoRecurso extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tipo = $this->modelo->tipo;

        return [
            'id' => $this->id,
            'codigo_interno' => $this->codigo_interno,
            'codigo_patrimonial' => $this->codigo_patrimonial,
            'pendiente_codigo' => $this->pendienteDeCodigo(),
            'nombre' => $this->nombre,
            'tipo' => [
                'id' => $tipo->id, 'nombre' => $tipo->nombre, 'icono' => $tipo->icono,
                'es_pasivo' => $tipo->es_pasivo, 'es_rack' => $tipo->es_rack,
            ],
            'marca' => ['id' => $this->fabricante->id, 'nombre' => $this->fabricante->nombre],
            'modelo' => [
                'id' => $this->modelo->id, 'nombre' => $this->modelo->nombre,
                'estado_revision' => $this->modelo->estado_revision, 'unidades_rack' => $this->modelo->unidades_rack,
            ],
            'numero_serie' => $this->numero_serie,
            'direccion_mac' => $this->direccion_mac === null ? null : Str::upper($this->direccion_mac),
            'estado' => $this->estado,
            // Null: por ubicar (se ubica arrastrándolo a un ambiente en el diagramador).
            'ubicacion' => $this->ambiente ? ['ambiente_id' => $this->ambiente_id, 'piso_id' => $this->ambiente->piso_id, 'edificio_id' => $this->ambiente->piso->edificio_id, 'nombre' => $this->ubicacion($this->ambiente)] : null,
            // Dato personal: solo para quien gestiona o asigna custodios.
            'custodio' => $this->when(
                $request->user()->can('viewAny', Custodio::class),
                fn () => $this->custodio ? ['id' => $this->custodio->id, 'nombre_completo' => $this->custodio->nombre_completo, 'activo' => $this->custodio->activo] : null,
            ),
            'nombre_stack' => $this->nombre_stack,
            'montaje' => $this->rack_id === null ? null : [
                'rack' => ['id' => $this->rack->id, 'nombre' => $this->rack->nombre],
                'posicion' => $this->posicion_rack_u,
                'unidades' => $this->unidades_rack,
                'texto' => $this->posicionesEnRack(),
            ],
            'capacidad_rack_u' => $this->capacidad_rack_u,
            // Posiciones ocupadas del rack, de arriba abajo; las demás están libres (RF-06).
            'ocupacion' => $this->whenLoaded('montados', fn () => [
                'u_libres' => $this->capacidad_rack_u - $this->montados->sum('unidades_rack'),
                'equipos' => $this->montados->map(fn ($m) => [
                    'id' => $m->id,
                    'nombre' => $m->nombre,
                    'codigo_interno' => $m->codigo_interno,
                    'icono' => $m->modelo->tipo->icono,
                    'estado' => $m->estado,
                    'posicion' => $m->posicion_rack_u,
                    'unidades' => $m->unidades_rack,
                ]),
            ]),
            // Solo en la ficha
            $this->mergeWhen($this->relationLoaded('interfaces'), fn () => [
                'fecha_adquisicion' => $this->fecha_adquisicion?->toDateString(),
                'proveedor' => $this->proveedor,
                'garantia_hasta' => $this->garantia_hasta?->toDateString(),
                'version' => $this->version_bloqueo,
                'puede_editar' => ! $this->estaDadoDeBaja() && $request->user()->can('update', $this->resource),
                'puede_adjuntar' => ! $this->estaDadoDeBaja() && $request->user()->can('adjuntar', $this->resource),
                'puede_operar' => ! $this->estaDadoDeBaja() && $request->user()->can('operar', $this->resource),
                'puede_quitar' => ! $this->estaDadoDeBaja() && $this->ambiente_id !== null && $request->user()->can('quitar', $this->resource),
                'puede_conectar' => $request->user()->can('conectar', $this->resource),
                'estados_siguientes' => Dispositivo::TRANSICIONES[$this->estado],
                'referencia_baja' => $this->referencia_baja,
                'atributos' => $tipo->atributos->map(fn (DefinicionAtributo $a) => [
                    'id' => $a->id,
                    'clave' => $a->clave,
                    'etiqueta' => $a->etiqueta,
                    'tipo_dato' => $a->tipo_dato,
                    'obligatorio' => $a->obligatorio,
                    'opciones' => $a->opciones,
                    'valor' => $this->atributos[$a->clave] ?? null,
                ]),
                'interfaces' => $this->interfaces->map(fn (Interfaz $i) => (new InterfazRecurso($i))->toArray($request)),
            ]),
        ];
    }

    /** "Central / Edificio B / Piso 2 / Laboratorio 3" */
    private function ubicacion(Ambiente $ambiente): string
    {
        $piso = $ambiente->piso;

        return implode(' / ', [$piso->edificio->sede->nombre, $piso->edificio->nombre, $piso->nombre, $ambiente->nombre]);
    }
}
