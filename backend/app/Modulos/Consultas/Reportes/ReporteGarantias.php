<?php

namespace App\Modulos\Consultas\Reportes;

use App\Compartido\Fechas;
use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\ConsultaInventario;
use App\Modulos\Dispositivos\Servicios\DescripcionEvento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Garantías vencidas o que vencen pronto, sin los equipos dados de baja (RF-44). */
class ReporteGarantias implements Reporte
{
    use ConPaginas;

    private const PLAZOS = [
        'vencidas' => 'vencidas', 'en_30' => 'vencen en 30 días', 'en_60' => 'vencen en 60 días', 'en_90' => 'vencen en 90 días',
        'sin_dato' => 'sin fecha registrada',
    ];

    public function __construct(private ConsultaInventario $inventario) {}

    public function titulo(): string
    {
        return 'Reporte de garantías';
    }

    public function datos(Request $request): array
    {
        $plazo = $this->plazo($request);

        return ['plazo' => $plazo, ...$this->pagina(
            $this->conDatos($this->consulta($request, $plazo))->paginate(15),
            fn (Dispositivo $d) => [
                'id' => $d->id,
                'nombre' => $d->nombre,
                'tipo' => ['nombre' => $d->modelo->tipo->nombre, 'icono' => $d->modelo->tipo->icono],
                'marca' => $d->fabricante->nombre,
                'modelo' => $d->modelo->nombre,
                'proveedor' => $d->proveedor,
                'lugar' => DescripcionEvento::lugar($d->ambiente),
                'garantia_hasta' => $d->garantia_hasta?->toDateString(),
                'dias' => $this->dias($d),
            ],
            array_map(fn (string $plazo) => $this->consulta($request, $plazo)->count(), array_combine(array_keys(self::PLAZOS), array_keys(self::PLAZOS))),
        )];
    }

    public function filtros(Request $request): array
    {
        return ['Garantías' => self::PLAZOS[$this->plazo($request)], ...$this->inventario->textoFiltros($request)];
    }

    public function hojas(Request $request): array
    {
        $consulta = $this->consulta($request, $this->plazo($request));

        return [new Hoja('Garantías', ['Equipo', 'Tipo', 'Marca', 'Modelo', 'N.º de serie', 'Proveedor', 'Ubicación', 'Garantía hasta', 'Días'],
            (clone $consulta)->count(), fn () => $this->conDatos($consulta)->lazy(500)->map(fn (Dispositivo $d) => [
                $d->nombre, $d->modelo->tipo->nombre, $d->fabricante->nombre, $d->modelo->nombre, $d->numero_serie, $d->proveedor,
                DescripcionEvento::lugar($d->ambiente) ?? 'Por ubicar', $d->garantia_hasta?->format('d/m/Y'), $this->dias($d),
            ]), ancha: ['Equipo', 'Ubicación', 'Proveedor'])];
    }

    /** El elegido o, sin elegir, el más urgente que tenga equipos. */
    private function plazo(Request $request): string
    {
        return $request->validate(['plazo' => ['nullable', Rule::in(array_keys(self::PLAZOS))]])['plazo']
            ?? collect(array_keys(self::PLAZOS))->first(fn (string $plazo) => $this->consulta($request, $plazo)->exists(), 'en_30');
    }

    /** Días que faltan; negativos si ya venció. */
    private function dias(Dispositivo $d): ?int
    {
        return $d->garantia_hasta ? (int) round((strtotime($d->garantia_hasta->toDateString()) - strtotime(Fechas::hoy()->toDateString())) / 86400) : null;
    }

    private function consulta(Request $request, string $plazo): Builder
    {
        $hoy = Fechas::hoy();
        $consulta = $this->inventario->filtrar($request)->vigentes();

        return match ($plazo) {
            'vencidas' => $consulta->where('garantia_hasta', '<', $hoy->toDateString()),
            // Los pasivos no llevan garantía: no cuentan como dato faltante.
            'sin_dato' => $consulta->whereNull('garantia_hasta')->whereHas('modelo.tipo', fn ($t) => $t->where('es_pasivo', false)),
            default => $consulta->whereBetween('garantia_hasta', [$hoy->toDateString(), $hoy->copy()->addDays((int) substr($plazo, 3))->toDateString()]),
        };
    }

    private function conDatos(Builder $consulta): Builder
    {
        return $consulta->with('modelo.tipo', 'fabricante', 'ambiente.piso.edificio')->orderBy('garantia_hasta')->orderBy('nombre')->orderBy('id');
    }
}
