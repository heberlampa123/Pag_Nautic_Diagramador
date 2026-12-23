<?php

namespace App\Modulos\Dispositivos\Servicios;

use App\Compartido\Fechas;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Politicas\DispositivoPolitica;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Servicios\ServicioAccesoInfraestructura;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Los equipos que cada usuario ve, con los filtros del inventario. Lo usan la lista, los reportes y sus exportaciones: los totales coinciden. */
class ConsultaInventario
{
    /** Filtros de la dirección → cómo se nombran en una exportación, y la tabla de donde sale su nombre. */
    private const NOMBRES = [
        'categoria_id' => ['Categoría', 'categorias_dispositivo'], 'tipo_id' => ['Tipo', 'tipos_dispositivo'],
        'marca_id' => ['Marca', 'fabricantes'], 'sede_id' => ['Sede', 'sedes'], 'edificio_id' => ['Edificio', 'edificios'],
        'piso_id' => ['Piso', 'pisos'], 'ambiente_id' => ['Ambiente', 'ambientes'],
    ];

    public function __construct(private ServicioAccesoInfraestructura $acceso) {}

    public function visibles(Usuario $usuario): Builder
    {
        return Dispositivo::query()->where(fn ($q) => $q
            ->whereIn('ambiente_id', $this->acceso->filtrarVisibles(Ambiente::query(), $usuario, Ambiente::NIVEL)->select('id'))
            ->when(DispositivoPolitica::veePorUbicar($usuario), fn ($q) => $q->orWhereNull('ambiente_id')));
    }

    /**
     * Filtros del inventario (RF-26): ?buscar, ?categoria_id, ?tipo_id, ?marca_id, ?modelo_id, ?estado, ?sede_id, ?edificio_id, ?piso_id,
     * ?ambiente_id, ?custodio_id, ?sin_custodio=1, ?garantia=vigente|vencida|sin_dato, ?montaje=en_rack|sin_rack, ?pendientes=1,
     * ?vigentes=1 (sin los dados de baja), ?es_rack=1, ?por_ubicar=1, ?ubicados=1
     */
    public function filtrar(Request $request): Builder
    {
        $veCustodios = $request->user()->can('viewAny', Custodio::class);

        return $this->lugar($this->visibles($request->user()), $request)
            ->when($request->boolean('por_ubicar'), fn ($q) => $q->whereNull('ambiente_id'))
            ->when($request->boolean('ubicados'), fn ($q) => $q->whereNotNull('ambiente_id'))
            ->when($request->string('buscar')->trim()->value(), fn ($q, $texto) => self::buscar($q, $texto, $veCustodios))
            ->when($request->integer('marca_id'), fn ($q, $id) => $q->where('fabricante_id', $id))
            ->when($request->integer('modelo_id'), fn ($q, $id) => $q->where('modelo_dispositivo_id', $id))
            ->when($request->integer('custodio_id') && $veCustodios, fn ($q) => $q->where('custodio_id', $request->integer('custodio_id')))
            ->when($request->boolean('sin_custodio') && $veCustodios, fn ($q) => $q->whereNull('custodio_id'))
            ->when($request->query('garantia'), fn ($q, $garantia) => match ($garantia) {
                'vigente' => $q->whereDate('garantia_hasta', '>=', Fechas::hoy()),
                'vencida' => $q->whereDate('garantia_hasta', '<', Fechas::hoy()),
                'sin_dato' => $q->whereNull('garantia_hasta'),
                default => $q,
            })
            ->when($request->query('montaje'), fn ($q, $montaje) => match ($montaje) {
                'en_rack' => $q->whereNotNull('rack_id'),
                'sin_rack' => $q->whereNull('rack_id'),
                default => $q,
            })
            ->when($request->integer('tipo_id'), fn ($q, $id) => $q->whereHas('modelo', fn ($m) => $m->where('tipo_dispositivo_id', $id)))
            ->when($request->integer('categoria_id'), fn ($q, $id) => $q->whereHas('modelo.tipo', fn ($t) => $t->where('categoria_dispositivo_id', $id)))
            ->when($request->query('estado'), fn ($q, $estado) => $q->where('estado', $estado))
            ->when($request->boolean('vigentes'), fn ($q) => $q->where('estado', '!=', Dispositivo::DADO_DE_BAJA))
            ->when($request->boolean('es_rack'), fn ($q) => $q->whereHas('modelo.tipo', fn ($t) => $t->where('es_rack', true)))
            ->when($request->boolean('pendientes'), fn ($q) => $q
                ->whereNull('codigo_patrimonial')
                ->whereHas('modelo.tipo', fn ($t) => $t->where('es_pasivo', false)));
    }

    /** Solo los filtros de lugar, sobre cualquier consulta de dispositivos. */
    public function lugar(Builder $consulta, Request $request): Builder
    {
        return $consulta
            ->when($request->integer('ambiente_id'), fn ($q, $id) => $q->where('ambiente_id', $id))
            ->when($request->integer('piso_id'), fn ($q, $id) => $q->whereHas('ambiente', fn ($a) => $a->where('piso_id', $id)))
            ->when($request->integer('edificio_id'), fn ($q, $id) => $q->whereHas('ambiente.piso', fn ($p) => $p->where('edificio_id', $id)))
            ->when($request->integer('sede_id'), fn ($q, $id) => $q->whereHas('ambiente.piso.edificio', fn ($e) => $e->where('sede_id', $id)));
    }

    /** Nombre, códigos, serie, MAC, marca, modelo y, para quien ve custodios, el custodio (RF-26). */
    public static function buscar(Builder $consulta, string $texto, bool $conCustodio = false): Builder
    {
        $mac = preg_replace('/[:.\-\s]/', '', $texto);

        return $consulta->where(fn ($q) => $q
            ->whereLike('nombre', "%{$texto}%")
            ->orWhereLike('codigo_interno', "%{$texto}%")
            ->orWhereLike('codigo_patrimonial', "%{$texto}%")
            ->orWhereLike('numero_serie', "%{$texto}%")
            ->orWhereHas('modelo', fn ($m) => $m->whereLike('nombre', "%{$texto}%"))
            ->orWhereHas('fabricante', fn ($m) => $m->whereLike('nombre', "%{$texto}%"))
            ->when(ctype_xdigit($mac), fn ($q) => $q->orWhereRaw("replace(direccion_mac::text, ':', '') like ?", ['%'.strtolower($mac).'%'])
                // Las de los puertos, solo con la MAC casi completa: un número corto daría coincidencias sin sentido.
                ->when(strlen($mac) >= 6, fn ($q) => $q->orWhereHas('interfaces', fn ($i) => $i->whereRaw("replace(direccion_mac::text, ':', '') like ?", ['%'.strtolower($mac).'%']))))
            ->when($conCustodio, fn ($q) => $q->orWhereHas('custodio', fn ($c) => $c->whereLike('nombre_completo', "%{$texto}%"))));
    }

    /** @return array<string, string> los filtros elegidos, para el encabezado de una exportación */
    public function textoFiltros(Request $request): array
    {
        $textos = ['Búsqueda' => $request->string('buscar')->trim()->value()];
        foreach (self::NOMBRES as $campo => [$etiqueta, $tabla]) {
            $id = $request->integer($campo);
            $textos[$etiqueta] = $id ? DB::table($tabla)->where('id', $id)->value('nombre') : null;
        }
        if ($request->integer('custodio_id') && $request->user()->can('viewAny', Custodio::class)) {
            $textos['Custodio'] = DB::table('custodios')->where('id', $request->integer('custodio_id'))->value('nombre_completo');
        }
        $textos['Estado'] = Dispositivo::ETIQUETAS_ESTADO[$request->query('estado')] ?? null;
        $textos['Código patrimonial'] = $request->boolean('pendientes') ? 'pendiente' : null;
        $textos['Ubicación'] = $request->boolean('por_ubicar') ? 'por ubicar' : null;

        return array_filter($textos);
    }
}
