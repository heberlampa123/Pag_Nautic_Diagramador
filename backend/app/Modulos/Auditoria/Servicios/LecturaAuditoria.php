<?php

namespace App\Modulos\Auditoria\Servicios;

use App\Compartido\Fechas;
use App\Modulos\Auditoria\Modelos\Auditoria;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Traduce los registros a palabras: qué elemento era y qué campos cambiaron, con nombres en lugar de números. */
class LecturaAuditoria
{
    private const RESERVADO = '(reservado)';

    /** @var array<string, array<int, string>> tipo → id → nombre */
    private array $nombres = [];

    private bool $veCustodios;

    /** @param  iterable<Auditoria>  $registros  los que se van a leer: sus nombres se buscan juntos */
    public function __construct(iterable $registros, Usuario $lector, private ServicioAmbitos $ambitos)
    {
        $this->veCustodios = $lector->can('viewAny', Custodio::class);
        $ids = [];
        foreach ($registros as $r) {
            $tipo = self::tipo($r->auditable_tipo);
            if ($r->auditable_id) {
                $ids[$tipo][] = $r->auditable_id;
            }
            foreach ([$r->valores_anteriores ?? [], $r->valores_nuevos ?? []] as $valores) {
                foreach ($valores as $campo => $id) {
                    if (is_numeric($id) && ($referido = self::referencia($campo, $tipo))) {
                        $ids[$referido][] = (int) $id;
                    }
                }
            }
        }
        foreach ($ids as $tipo => $lista) {
            if ($sql = CatalogoAuditoria::TIPOS[$tipo][2] ?? null) {
                $this->nombres[$tipo] = DB::table(DB::raw("({$sql}) as x"))->whereIn('id', array_unique($lista))->pluck('nombre', 'id')->all();
            }
        }
    }

    /** Nombre corto del tipo; los registros antiguos guardaron la clase completa. */
    public static function tipo(?string $guardado): string
    {
        return str_contains($guardado ?? '', '\\') ? (string) array_search($guardado, Relation::morphMap(), true) : (string) $guardado;
    }

    /** @return array<string, mixed> */
    public function fila(Auditoria $r): array
    {
        $tipo = self::tipo($r->auditable_tipo);
        $valores = ($r->valores_nuevos ?? []) + ($r->valores_anteriores ?? []);
        $dispositivo = $tipo === 'dispositivo' ? $r->auditable_id : ($valores['dispositivo_id'] ?? 0);

        return [
            'id' => $r->id,
            'ocurrido_en' => $r->created_at->toIso8601String(),
            'evento' => $r->evento,
            'accion' => CatalogoAuditoria::ACCIONES[$r->evento] ?? Str::headline($r->evento),
            'modulo' => CatalogoAuditoria::TIPOS[$tipo][1] ?? null,
            'tipo' => CatalogoAuditoria::TIPOS[$tipo][0] ?? ['exportacion' => 'Reporte', 'importacion' => 'Planilla', 'inicio_fallido' => 'Usuario'][$r->evento] ?? 'Sistema',
            'elemento' => $this->elemento($r, $tipo, $valores),
            'resumen' => $this->resumen($r),
            'usuario' => $r->usuario?->nombre,
            // El equipo, si sigue en el inventario: sus detalles se abren desde aquí.
            'dispositivo_id' => isset($this->nombres['dispositivo'][$dispositivo]) ? (int) $dispositivo : null,
        ];
    }

    /** @return list<array{campo: string, antes: ?string, despues: ?string}> */
    public function cambios(Auditoria $r): array
    {
        $antes = $r->valores_anteriores ?? [];
        $despues = $r->valores_nuevos ?? [];
        $tipo = self::tipo($r->auditable_tipo);
        $cambios = [];
        foreach (array_unique([...array_keys($despues), ...array_keys($antes)]) as $campo) {
            $a = $this->valor($campo, $antes[$campo] ?? null, $antes, $tipo);
            $d = $this->valor($campo, $despues[$campo] ?? null, $despues, $tipo);
            if (in_array($campo, CatalogoAuditoria::SIN_MOSTRAR, true) || ($a === null && $d === null)) {
                continue;
            }
            $nombre = CatalogoAuditoria::CAMPOS[$campo] ?? Str::ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $campo)));
            $cambios[] = ['campo' => $nombre, 'antes' => $a, 'despues' => $d];
        }

        return $cambios;
    }

    private function elemento(Auditoria $r, string $tipo, array $valores): string
    {
        if ($tipo === '') {
            return $valores['reporte'] ?? $valores['archivo'] ?? $valores['usuario'] ?? '—';
        }
        if ($tipo === 'custodio' && ! $this->veCustodios) {
            return self::RESERVADO;
        }
        $equipo = $this->nombres['dispositivo'][$valores['dispositivo_id'] ?? 0] ?? null;

        // Si ya no existe, el nombre que quedó en el registro.
        return $this->nombres[$tipo][$r->auditable_id]
            ?? $valores['nombre'] ?? $valores['nombre_completo'] ?? $valores['nombre_original'] ?? $valores['etiqueta'] ?? $valores['ssid']
            ?? (isset($valores['direccion']) ? $valores['direccion'].($equipo ? " para {$equipo}" : '') : null)
            ?? $equipo ?? "N.º {$r->auditable_id}";
    }

    private function resumen(Auditoria $r): ?string
    {
        $cambios = $this->cambios($r);
        $nuevos = array_column($cambios, 'despues', 'campo');
        if ($r->evento === 'exportacion') {
            return "{$nuevos['Formato']}, {$nuevos['Filas']} filas";
        }
        if ($r->evento === 'inicio_fallido') {
            return $nuevos['Motivo'] ?? null;
        }
        if (in_array($r->evento, ['creado', 'eliminado', 'permisos_actualizados'], true) || $cambios === []) {
            return null;
        }
        $corto = fn (?string $v) => Str::limit($v ?? 'vacío', 40);
        $textos = array_map(fn (array $c) => match (true) {
            $c['antes'] === Auditoria::OCULTO || $c['despues'] === Auditoria::OCULTO => "{$c['campo']}: cambió",
            $r->evento === 'actualizado' => "{$c['campo']}: {$corto($c['antes'])} → {$corto($c['despues'])}",
            default => "{$c['campo']}: {$corto($c['despues'])}",
        }, $cambios);
        $mas = count($textos) - 2;

        return implode(' · ', array_slice($textos, 0, 2)).($mas > 0 ? " y {$mas} más" : '');
    }

    /** Tipo del elemento al que apunta un campo. `padre_id` apunta a otro del mismo tipo. */
    private static function referencia(string $campo, string $tipo): ?string
    {
        return $campo === 'padre_id' ? $tipo : (CatalogoAuditoria::REFERENCIAS[$campo] ?? null);
    }

    private function valor(string $campo, mixed $v, array $valores, string $tipo): ?string
    {
        if ($v === null || $v === '' || $v === []) {
            return null;
        }
        if (is_bool($v)) {
            return $v ? 'Sí' : 'No';
        }
        if (is_array($v)) {
            return implode(', ', array_map(function (int|string $clave, mixed $x) {
                $texto = is_bool($x) ? ($x ? 'Sí' : 'No') : (is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE) : $x);

                return is_int($clave) ? $texto : Str::ucfirst(str_replace('_', ' ', $clave)).": {$texto}";
            }, array_keys($v), $v));
        }
        if ($referido = self::referencia($campo, $tipo)) {
            return $referido === 'custodio' && ! $this->veCustodios ? self::RESERVADO : ($this->nombres[$referido][(int) $v] ?? "N.º {$v} (ya no existe)");
        }
        if ($campo === 'ambito_id') {
            return isset($valores['ambito_tipo']) ? $this->ambitos->nombre($valores['ambito_tipo'], (int) $v) : "N.º {$v}";
        }
        if (is_string($v) && preg_match('/^\d{4}-\d\d-\d\d(T|$)/', $v)) {
            return in_array($campo, CatalogoAuditoria::DIAS, true) ? Carbon::parse($v)->format('d/m/Y') : Fechas::texto(Carbon::parse($v));
        }

        return CatalogoAuditoria::VALORES[$campo][$v] ?? (string) $v;
    }
}
