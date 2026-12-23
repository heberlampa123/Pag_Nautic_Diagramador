<?php

namespace App\Modulos\Seguridad\Servicios;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ámbitos donde se asigna un rol: institución › sede › edificio › piso › ambiente.
 * Un ámbito incluye todo lo que está debajo.
 */
class ServicioAmbitos
{
    public const TIPOS = ['institucion', 'sede', 'edificio', 'piso', 'ambiente'];

    public const TABLAS = ['sede' => 'sedes', 'edificio' => 'edificios', 'piso' => 'pisos', 'ambiente' => 'ambientes'];

    /** Columna que apunta al nivel superior. */
    private const PADRE = ['edificio' => ['sede', 'sede_id'], 'piso' => ['edificio', 'edificio_id'], 'ambiente' => ['piso', 'piso_id']];

    /** Padre de cada lugar ya consultado en esta petición. @var array<string, int|null> */
    private array $cachePadre = [];

    /** Ámbitos vigentes de un tipo, con el nombre completo (ej. "Central / Edificio A"). */
    public function opciones(string $tipo): Collection
    {
        return $this->consulta($tipo)?->orderBy('nombre')->get() ?? collect();
    }

    public function nombre(string $tipo, ?int $id): string
    {
        if ($tipo === 'institucion') {
            return 'Toda la institución';
        }

        return $this->consulta($tipo)?->where("{$this->alias($tipo)}.id", $id)->first()?->nombre ?? "#{$id}";
    }

    public function existe(string $tipo, ?int $id): bool
    {
        return $tipo === 'institucion'
            ? $id === null
            : (bool) $this->consulta($tipo)?->where("{$this->alias($tipo)}.id", $id)->exists();
    }

    /**
     * Padres ya conocidos (por ejemplo, los ambientes de un piso cargado): ancestros() no los vuelve a consultar.
     *
     * @param  array<int, int>  $padres  id del lugar → id de su padre
     */
    public function recordarPadres(string $tipo, array $padres): void
    {
        foreach ($padres as $id => $padre) {
            $this->cachePadre["{$tipo}:{$id}"] = $padre;
        }
    }

    /**
     * El lugar y todos los que lo contienen, de abajo hacia arriba, terminando en la institución.
     *
     * @return list<array{0: string, 1: int|null}>
     */
    public function ancestros(string $tipo, ?int $id): array
    {
        if ($tipo === 'institucion') {
            return [['institucion', null]];
        }

        $cadena = [[$tipo, $id]];
        while (isset(self::PADRE[$tipo]) && $id !== null) {
            [$tipoPadre, $columna] = self::PADRE[$tipo];
            // Cada paso se guarda: los ambientes de un mismo piso comparten piso, edificio y sede.
            $id = $this->cachePadre["{$tipo}:{$id}"] ??= DB::table(self::TABLAS[$tipo])->where('id', $id)->value($columna);
            $tipo = $tipoPadre;
            $cadena[] = [$tipo, $id];
        }
        $cadena[] = ['institucion', null];

        return $cadena;
    }

    /**
     * Ids del nivel pedido que están dentro del ámbito dado (o lo contienen, para poder navegar hasta él).
     *
     * @return list<int>
     */
    public function idsRelacionados(string $nivel, string $tipo, int $id): array
    {
        $orden = array_flip(self::TIPOS);

        // El nivel pedido está por encima (o es el mismo): el ancestro de ese nivel.
        if ($orden[$nivel] <= $orden[$tipo]) {
            foreach ($this->ancestros($tipo, $id) as [$t, $i]) {
                if ($t === $nivel) {
                    return [$i];
                }
            }

            return [];
        }

        // El nivel pedido está por debajo: todos sus descendientes de ese nivel.
        $ids = [$id];
        $actual = $tipo;
        foreach (self::PADRE as $hijo => [$padre, $columna]) {
            if ($padre === $actual && $orden[$hijo] <= $orden[$nivel]) {
                $ids = DB::table(self::TABLAS[$hijo])->whereIn($columna, $ids)->pluck('id')->all();
                $actual = $hijo;
            }
        }

        return $ids;
    }

    private function alias(string $tipo): string
    {
        return ['sede' => 's', 'edificio' => 'e', 'piso' => 'p', 'ambiente' => 'a'][$tipo];
    }

    private function consulta(string $tipo)
    {
        $sede = DB::table('sedes as s')->whereNull('s.dado_de_baja_en');

        return match ($tipo) {
            'sede' => $sede->select('s.id', 's.nombre'),
            'edificio' => $sede->join('edificios as e', 'e.sede_id', '=', 's.id')->whereNull('e.dado_de_baja_en')
                ->select('e.id', DB::raw("s.nombre || ' / ' || e.nombre as nombre")),
            'piso' => $sede->join('edificios as e', 'e.sede_id', '=', 's.id')->join('pisos as p', 'p.edificio_id', '=', 'e.id')
                ->whereNull('e.dado_de_baja_en')->whereNull('p.dado_de_baja_en')
                ->select('p.id', DB::raw("s.nombre || ' / ' || e.nombre || ' / ' || p.nombre as nombre")),
            'ambiente' => $sede->join('edificios as e', 'e.sede_id', '=', 's.id')->join('pisos as p', 'p.edificio_id', '=', 'e.id')
                ->join('ambientes as a', 'a.piso_id', '=', 'p.id')
                ->whereNull('e.dado_de_baja_en')->whereNull('p.dado_de_baja_en')->whereNull('a.dado_de_baja_en')
                ->select('a.id', DB::raw("s.nombre || ' / ' || e.nombre || ' / ' || p.nombre || ' / ' || a.nombre as nombre")),
            default => null,
        };
    }
}
