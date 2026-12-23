<?php

namespace App\Modulos\Auditoria\Controladores;

use App\Compartido\Fechas;
use App\Http\Controllers\Controller;
use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Auditoria\Servicios\CatalogoAuditoria;
use App\Modulos\Auditoria\Servicios\ConsultaAuditoria;
use App\Modulos\Auditoria\Servicios\LecturaAuditoria;
use App\Modulos\Consultas\Servicios\Hoja;
use App\Modulos\Consultas\Servicios\ServicioExportacion;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Consulta de la auditoría por fechas, usuario y dispositivo, con el valor anterior y el nuevo (RF-41). Solo lectura. */
class AuditoriaControlador extends Controller
{
    private const REGLA_GRUPO = ['grupo' => ['nullable', 'in:cambios,accesos']];

    public function __construct(private ConsultaAuditoria $consulta, private ServicioAmbitos $ambitos) {}

    public function index(Request $request): JsonResponse
    {
        $pagina = $this->consulta->filtrar($this->lector($request), $this->validar($request))
            ->with('usuario')->orderByDesc('created_at')->orderByDesc('id')->paginate(15);
        $lectura = $this->lectura($pagina->items(), $request);

        return response()->json([
            'data' => array_map(fn (Auditoria $r) => $lectura->fila($r), $pagina->items()),
            'meta' => ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'total' => $pagina->total(), 'per_page' => $pagina->perPage()],
        ]);
    }

    /** Lo que se puede elegir en los filtros: solo acciones y usuarios con registros visibles. */
    public function opciones(Request $request): JsonResponse
    {
        $f = $request->validate(self::REGLA_GRUPO);
        $visibles = ConsultaAuditoria::deGrupo($this->consulta->visibles($this->lector($request)), $f['grupo'] ?? null);
        $lista = fn (array $textos) => array_map(fn ($id, $nombre) => compact('id', 'nombre'), array_keys($textos), $textos);

        return response()->json(['data' => [
            'acciones' => $lista(array_intersect_key(CatalogoAuditoria::ACCIONES, (clone $visibles)->distinct()->pluck('evento', 'evento')->all())),
            'modulos' => $lista(CatalogoAuditoria::MODULOS),
            // En un solo ámbito no se ven accesos ni exportaciones: no son de ningún lugar.
            've_accesos' => $this->consulta->veTodo($request->user()),
            'usuarios' => Usuario::whereIn('id', (clone $visibles)->select('usuario_id'))->orderBy('nombre')->get(['id', 'nombre'])->toArray(),
        ]]);
    }

    public function show(Request $request, int $registro): JsonResponse
    {
        $r = $this->consulta->visibles($this->lector($request))->with('usuario')->findOrFail($registro);
        $lectura = $this->lectura([$r], $request);

        return response()->json(['data' => [
            ...$lectura->fila($r),
            'cambios' => $lectura->cambios($r),
            // Desde dónde lo hizo: solo para quien audita toda la institución.
            'origen' => $this->consulta->veTodo($request->user()) ? ['ip' => $r->direccion_ip, 'navegador' => self::navegador($r->agente_usuario)] : null,
        ]]);
    }

    public function exportar(Request $request, ServicioExportacion $exportacion): StreamedResponse
    {
        $f = $this->validar($request);
        $usuario = $this->lector($request);
        $consulta = fn () => $this->consulta->filtrar($usuario, $f);
        $filtros = Fechas::textoFiltros($f) + array_filter([
            'Registros' => CatalogoAuditoria::GRUPOS[$f['grupo'] ?? ''] ?? null,
            'Búsqueda' => $f['buscar'] ?? null,
            'Usuario' => isset($f['usuario_id']) ? Usuario::whereKey($f['usuario_id'])->value('nombre') : null,
            'Acción' => CatalogoAuditoria::ACCIONES[$f['evento'] ?? ''] ?? null,
            'Módulo' => CatalogoAuditoria::MODULOS[$f['modulo'] ?? ''] ?? null,
        ]);

        return $exportacion->descargar($request, 'Auditoría', $filtros, [
            new Hoja('Auditoría', ['Fecha', 'Usuario', 'Acción', 'Elemento', 'Nombre', 'Detalle'], $consulta()->count(), function () use ($consulta, $request) {
                foreach ($consulta()->with('usuario')->orderByDesc('created_at')->orderByDesc('id')->lazy(500)->chunk(500) as $registros) {
                    $registros = $registros->collect();
                    $lectura = $this->lectura($registros, $request);
                    foreach ($registros as $r) {
                        $fila = $lectura->fila($r);
                        yield [Fechas::texto($r->created_at), $fila['usuario'] ?? 'Sistema', $fila['accion'], $fila['tipo'], $fila['elemento'], $fila['resumen']];
                    }
                }
            }, ancha: ['Nombre', 'Detalle']),
        ]);
    }

    private function lector(Request $request): Usuario
    {
        abort_unless($request->user()->tienePermiso('auditoria.ver'), 403);

        return $request->user();
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            ...Fechas::REGLAS,
            ...self::REGLA_GRUPO,
            'buscar' => ['nullable', 'string', 'max:100'],
            'usuario_id' => ['nullable', 'integer'],
            'evento' => ['nullable', Rule::in(array_keys(CatalogoAuditoria::ACCIONES))],
            'modulo' => ['nullable', Rule::in(array_keys(CatalogoAuditoria::MODULOS))],
        ], Fechas::MENSAJES);
    }

    private function lectura(iterable $registros, Request $request): LecturaAuditoria
    {
        return new LecturaAuditoria($registros, $request->user(), $this->ambitos);
    }

    /** "Chrome en Windows" */
    private static function navegador(?string $agente): ?string
    {
        $buscar = fn (array $marcas) => array_values(array_filter($marcas, fn (string $marca) => str_contains($agente ?? '', $marca), ARRAY_FILTER_USE_KEY))[0] ?? null;
        $navegador = $buscar(['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari']);
        $sistema = $buscar(['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS' => 'Mac', 'Linux' => 'Linux']);

        return $navegador ? $navegador.($sistema ? " en {$sistema}" : '') : null;
    }
}
