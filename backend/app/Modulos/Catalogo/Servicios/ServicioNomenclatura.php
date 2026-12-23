<?php

namespace App\Modulos\Catalogo\Servicios;

use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Convenciones de nombres y propuesta de nombres únicos (RF-46).
 */
class ServicioNomenclatura
{
    /** @return list<array{objetivo: string, patron: string, variables: list<string>}> */
    public function convenciones(): array
    {
        $guardados = ConvencionNombre::pluck('patron', 'objetivo');
        $objetivos = array_keys(ConvencionNombre::PREDETERMINADOS);
        // Los puntos de red (rosetas) son de la próxima versión: su convención aparece cuando exista el tipo.
        if (TipoDispositivo::where('icono', 'punto_red')->doesntExist()) {
            $objetivos = array_values(array_diff($objetivos, ['punto_red']));
        }

        return array_map(fn (string $objetivo) => [
            'objetivo' => $objetivo,
            'patron' => $guardados[$objetivo] ?? ConvencionNombre::PREDETERMINADOS[$objetivo],
            'variables' => ConvencionNombre::variablesDe($objetivo),
        ], $objetivos);
    }

    public function guardar(string $objetivo, string $patron): void
    {
        ConvencionNombre::updateOrCreate(['objetivo' => $objetivo], ['patron' => $patron]);
    }

    /** Convención que le toca a un tipo. Las rosetas se reconocen por su ícono: los tipos no tienen otra marca. */
    public function objetivoDe(TipoDispositivo $tipo): string
    {
        return match (true) {
            $tipo->es_rack => 'rack',
            $tipo->icono === 'punto_red' => 'punto_red',
            default => 'dispositivo',
        };
    }

    /** Nombre libre según la convención. No se reserva: la unicidad se valida al guardar (RN-42). */
    public function proponer(string $objetivo, Ambiente $ambiente, ?TipoDispositivo $tipo = null): string
    {
        [$antes, $digitos, $despues] = $this->componer(ConvencionNombre::patronDe($objetivo), $this->valores($ambiente, $tipo));
        [$tabla, $columna, $maximo] = ConvencionNombre::DESTINOS[$objetivo];

        // El mayor número usado con ese mismo texto alrededor, más uno.
        $usado = (int) DB::table($tabla)
            ->selectRaw("max(substring(upper({$columna}) from ?)::bigint) as mayor", ['^'.preg_quote($antes).'([0-9]{1,9})'.preg_quote($despues).'$'])
            ->value('mayor');
        $nombre = $antes.Str::padLeft((string) ($usado + 1), $digitos, '0').$despues;

        if (Str::length($nombre) > $maximo) {
            throw ValidationException::withMessages([
                'nombre' => "El nombre propuesto supera los {$maximo} caracteres: acorte los códigos o la convención.",
            ]);
        }

        return $nombre;
    }

    /**
     * Al trasladar un equipo con su ambiente a otro piso: el nombre que tendría en el nuevo lugar con el
     * mismo correlativo. Null si su nombre no sigue la convención del lugar anterior o no cambia.
     */
    public function equivalente(string $nombre, string $objetivo, Ambiente $antes, Ambiente $ahora, ?TipoDispositivo $tipo = null): ?string
    {
        $patron = ConvencionNombre::patronDe($objetivo);
        [$prefijo, , $sufijo] = $this->componer($patron, $this->valores($antes, $tipo));
        if (! preg_match('/^'.preg_quote($prefijo, '/').'([0-9]{1,9})'.preg_quote($sufijo, '/').'$/', Str::upper($nombre), $numero)) {
            return null;
        }
        [$nuevoPrefijo, , $nuevoSufijo] = $this->componer($patron, $this->valores($ahora, $tipo));
        $nuevo = $nuevoPrefijo.$numero[1].$nuevoSufijo;

        return $nuevo === Str::upper($nombre) || Str::length($nuevo) > ConvencionNombre::DESTINOS[$objetivo][2] ? null : $nuevo;
    }

    /**
     * Reemplaza las variables y separa el patrón por su correlativo.
     *
     * @param  array<string, string>  $valores
     * @return array{0: string, 1: int, 2: string}
     */
    private function componer(string $patron, array $valores): array
    {
        preg_match('/\{n(?::(\d))?\}/', $patron, $correlativo);
        $partes = array_map(
            fn (string $parte) => Str::upper(preg_replace_callback('/\{([a-z]+)\}/', fn (array $v) => $valores[$v[1]] ?? '', $parte)),
            explode($correlativo[0], $patron, 2),
        );

        return [$partes[0], (int) ($correlativo[1] ?? 1), $partes[1]];
    }

    /** @return array<string, string> */
    private function valores(Ambiente $ambiente, ?TipoDispositivo $tipo): array
    {
        $ambiente->loadMissing('piso.edificio.sede');
        $piso = $ambiente->piso;

        return [
            'tipo' => $tipo ? ($tipo->prefijo_nombre ?? Str::substr($this->limpiar($tipo->nombre), 0, 3)) : '',
            'sede' => $this->limpiar($piso->edificio->sede->codigo),
            'edificio' => $this->limpiar($piso->edificio->codigo),
            'piso' => $piso->nivel < 0 ? 'S'.abs($piso->nivel) : (string) $piso->nivel,
            'ambiente' => $this->limpiar($ambiente->codigo ?? '') ?: $this->abreviar($ambiente->nombre),
        ];
    }

    /**
     * Nombre corto de un ambiente sin código: «Laboratorio 1» es LAB1, «Aula 101» AULA101, «Sala de Docentes»
     * SALADOC y «Centro de Procesamiento de Datos» CPD. Las siglas y los números se conservan.
     */
    private function abreviar(string $nombre): string
    {
        $partes = preg_split('/[^A-Za-z0-9]+/', Str::ascii($nombre), -1, PREG_SPLIT_NO_EMPTY);
        $partes = array_values(array_filter($partes, fn (string $p) => ! in_array(Str::lower($p), ['de', 'del', 'la', 'las', 'el', 'los', 'y', 'e', 'en', 'para'], true)));
        $mixto = $nombre !== Str::upper($nombre);
        $entera = fn (string $p) => preg_match('/\d/', $p) || ($mixto && $p === Str::upper($p));
        $palabras = count(array_filter($partes, fn (string $p) => strlen($p) > 1 && ! preg_match('/\d/', $p)));
        $letras = count($partes) === 1 ? 5 : ($palabras > 2 ? 1 : 3);
        $corto = implode('', array_map(fn (string $p) => $entera($p) || ($letras > 1 && strlen($p) <= 4) ? $p : substr($p, 0, $letras), $partes));

        return Str::substr(Str::upper($corto), 0, 12);
    }

    /** Solo letras sin tilde, números, guion, punto y guion bajo. */
    private function limpiar(string $texto): string
    {
        return preg_replace('/[^A-Z0-9._-]+/', '', Str::upper(Str::ascii($texto)));
    }
}
