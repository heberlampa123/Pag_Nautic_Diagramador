<?php

namespace App\Modulos\Importacion\Servicios;

use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Servicios\ServicioNomenclatura;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Servicios\Mac;
use App\Modulos\Dispositivos\Servicios\ServicioDispositivos;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Servicios\ServicioInfraestructura;
use App\Modulos\Seguridad\Modelos\Usuario;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Revisa las filas de una importación y, al confirmar, las aplica (RF-13, CU-06).
 * La revisión y la carga recorren el mismo código: lo que se mostró es lo que se guarda.
 * Los lugares nuevos de la hoja Estructura se pueden usar en la hoja Dispositivos del mismo archivo.
 */
class AnalisisImportacion
{
    /** Lugares nuevos: clave => id (null mientras solo se revisa). */
    private array $nuevos = [];

    /** Piso nuevo por nombre: clave del edificio|nombre => clave del piso. */
    private array $pisosPorNombre = [];

    /** Códigos de sede y de edificio que ya usa el archivo. */
    private array $codigos = [];

    /** Tipo de equipo => ícono. */
    private array $iconos = [];

    /** Valores únicos ya vistos en la hoja Dispositivos: campo|valor => fila. */
    private array $vistos = [];

    /**
     * @param  array<int, string>  $decisiones  fila => actualizar|omitir, para los conflictos
     */
    public function __construct(
        private Usuario $usuario,
        private bool $aplicar,
        private array $decisiones,
        private ServicioInfraestructura $infraestructura,
        private ServicioDispositivos $dispositivos,
        private ServicioNomenclatura $nomenclatura,
    ) {}

    public function ejecutar(array $hojas): array
    {
        $this->iconos = TipoDispositivo::pluck('icono', 'nombre')->mapWithKeys(fn ($icono, $nombre) => [$this->clave($nombre) => $icono])->all();
        $estructura = array_map(fn ($f) => ['fila' => $f['fila'], 'lugar' => [
            'nombre' => $f['datos']['ambiente'], 'dentro_de' => implode(' / ', array_filter([$f['datos']['sede'], $f['datos']['edificio'], $f['datos']['piso']], fn ($v) => $v !== null)),
        ]] + $this->filaEstructura($f['datos']), $hojas['estructura']);
        $dispositivos = array_map(fn ($f) => ['fila' => $f['fila'], 'equipo' => $this->comoVino($f['datos'])] + $this->filaDispositivo($f['fila'], $f['datos']), $hojas['dispositivos']);
        $contar = fn (array $filas, string $estado) => count(array_filter($filas, fn ($f) => $f['estado'] === $estado));

        return [
            'estructura' => $estructura,
            'dispositivos' => $dispositivos,
            'resumen' => [
                'lugares_nuevos' => $contar($estructura, 'nuevo'),
                'lugares_existentes' => $contar($estructura, 'existente'),
                'dispositivos_nuevos' => $contar($dispositivos, 'nuevo'),
                'por_ubicar' => count(array_filter($dispositivos, fn ($f) => $f['estado'] === 'nuevo' && $f['equipo']['ubicacion'] === null)),
                'conflictos' => $contar($dispositivos, 'conflicto'),
                'actualizados' => count(array_filter($dispositivos, fn ($f) => $f['estado'] === 'conflicto' && $f['decision'] === 'actualizar')),
                'errores' => $contar($estructura, 'error') + $contar($dispositivos, 'error'),
            ],
        ];
    }

    /** Lo que dice la fila, para reconocerla aunque tenga errores. */
    private function comoVino(array $d): array
    {
        return [
            'nombre' => $d['nombre'], 'tipo' => $d['tipo'], 'modelo' => $d['modelo'], 'codigo_patrimonial' => $d['codigo_patrimonial'],
            'ubicacion' => $d['ubicacion'], 'icono' => $this->iconos[$this->clave($d['tipo'] ?? '')] ?? null,
        ];
    }

    private function filaEstructura(array $d): array
    {
        $errores = $this->faltantes($d, ['sede' => 'Sede', 'edificio' => 'Edificio', 'piso' => 'Piso', 'ambiente' => 'Ambiente']);
        if ($d['nivel'] !== null && filter_var($d['nivel'], FILTER_VALIDATE_INT) === false) {
            $errores[] = ['nivel', 'El nivel debe ser un número entero.'];
        }
        if ($errores) {
            return $this->error($errores);
        }

        $crea = [];
        $sede = $this->sede($d['sede']);
        if (! $sede) {
            $errores = [...$errores, ...$this->validarCodigo('sede', $d['codigo_sede'], $d['sede'], fn () => Sede::whereRaw('lower(codigo) = lower(?)', [$d['codigo_sede']])->exists())];
            if (! $this->usuario->tienePermisoEn('importacion.ejecutar')) {
                $errores[] = ['sede', 'No tiene permiso para crear sedes.'];
            }
            $crea[] = 'sede';
        } elseif ($sede['baja']) {
            $errores[] = ['sede', "La sede «{$d['sede']}» está dada de baja."];
        }

        $edificio = $sede ? $this->edificio($sede, $d['edificio']) : null;
        if (! $edificio) {
            $errores = [...$errores, ...$this->validarCodigo('edificio', $d['codigo_edificio'], $d['edificio'], fn () => $sede && $sede['id']
                && Edificio::where('sede_id', $sede['id'])->whereRaw('lower(codigo) = lower(?)', [$d['codigo_edificio']])->exists(), $sede['clave'] ?? $d['sede'])];
            $errores = [...$errores, ...$this->permisoEn(Sede::NIVEL, $sede['id'] ?? null, 'edificios')];
            $crea[] = 'edificio';
        } elseif ($edificio['baja']) {
            $errores[] = ['edificio', "El edificio «{$d['edificio']}» está dado de baja."];
        }

        $piso = $edificio ? $this->piso($edificio, $d['piso'], $d['nivel']) : null;
        if (! $piso) {
            if ($d['nivel'] === null) {
                $errores[] = ['nivel', 'Indique el nivel del piso nuevo.'];
            }
            $errores = [...$errores, ...$this->permisoEn(Edificio::NIVEL, $edificio['id'] ?? null, 'pisos')];
            $crea[] = 'piso';
        } elseif ($piso['baja']) {
            $errores[] = ['piso', "El piso «{$d['piso']}» está dado de baja."];
        }

        $ambiente = $piso ? $this->ambiente($piso, $d['ambiente']) : null;
        $tipoAmbiente = null;
        if (! $ambiente) {
            $tipoAmbiente = TipoAmbiente::whereRaw('lower(nombre) = lower(?)', [$d['tipo_ambiente'] ?? ''])
                ->where('nombre', '!=', TipoAmbiente::AREAS_COMUNES)->first();
            if (! $tipoAmbiente) {
                $errores[] = ['tipo_ambiente', $d['tipo_ambiente'] === null ? 'Indique el tipo del ambiente nuevo.' : "No existe el tipo de ambiente «{$d['tipo_ambiente']}»."];
            }
            $errores = [...$errores, ...$this->permisoEn(Piso::NIVEL, $piso['id'] ?? null, 'ambientes')];
            $crea[] = 'ambiente';
        } elseif ($ambiente['baja']) {
            $errores[] = ['ambiente', "El ambiente «{$d['ambiente']}» está dado de baja."];
        }

        if ($errores) {
            return $this->error($errores);
        }
        if ($crea === []) {
            return ['estado' => 'existente', 'mensajes' => ['Ya existe.']];
        }

        $this->crearLugares($d, $sede, $edificio, $piso, $tipoAmbiente);

        return ['estado' => 'nuevo', 'mensajes' => ['Se crea: '.implode(', ', $crea).'.']];
    }

    /** Registra los lugares nuevos (y los crea al aplicar). */
    private function crearLugares(array $d, ?array $sede, ?array $edificio, ?array $piso, ?TipoAmbiente $tipoAmbiente): void
    {
        if (! $sede) {
            $sede = $this->nuevo('s:'.$this->clave($d['sede']), fn () => $this->infraestructura->crearSede(['nombre' => $d['sede'], 'codigo' => $d['codigo_sede']]));
        }
        if (! $edificio) {
            $edificio = $this->nuevo($sede['clave'].'|e:'.$this->clave($d['edificio']), fn () => $this->infraestructura->crearEdificio(
                Sede::findOrFail($sede['id']), ['nombre' => $d['edificio'], 'codigo' => $d['codigo_edificio']],
            ));
        }
        if (! $piso) {
            $piso = $this->nuevo($edificio['clave'].'|p:'.(int) $d['nivel'], fn () => $this->infraestructura->crearPiso(
                Edificio::findOrFail($edificio['id']), ['nombre' => $d['piso'], 'nivel' => (int) $d['nivel']],
            ));
            $this->pisosPorNombre[$edificio['clave'].'|'.$this->clave($d['piso'])] = $piso['clave'];
        }
        $this->nuevo($piso['clave'].'|a:'.$this->clave($d['ambiente']), fn () => $this->infraestructura->crearAmbiente(
            Piso::findOrFail($piso['id']), ['nombre' => $d['ambiente'], 'tipo_ambiente_id' => $tipoAmbiente->id],
        ));
    }

    private function nuevo(string $clave, callable $crear): array
    {
        $this->nuevos[$clave] = $this->aplicar ? $crear()->id : null;

        return ['clave' => $clave, 'id' => $this->nuevos[$clave], 'baja' => false];
    }

    private function sede(string $nombre): ?array
    {
        $clave = 's:'.$this->clave($nombre);

        return $this->lugar($clave, fn () => Sede::whereRaw('lower(nombre) = lower(?)', [$nombre])->first());
    }

    private function edificio(array $sede, string $nombre): ?array
    {
        $clave = $sede['clave'].'|e:'.$this->clave($nombre);

        return $this->lugar($clave, fn () => $sede['id'] ? Edificio::where('sede_id', $sede['id'])->whereRaw('lower(nombre) = lower(?)', [$nombre])->first() : null);
    }

    /** Por nivel si se indica; si no, por nombre. */
    private function piso(array $edificio, string $nombre, ?string $nivel): ?array
    {
        if ($nivel === null) {
            $clave = $this->pisosPorNombre[$edificio['clave'].'|'.$this->clave($nombre)] ?? null;
            if ($clave) {
                return ['clave' => $clave, 'id' => $this->nuevos[$clave], 'baja' => false];
            }
            $piso = $edificio['id'] ? Piso::where('edificio_id', $edificio['id'])->whereRaw('lower(nombre) = lower(?)', [$nombre])->orderBy('id')->first() : null;

            return $piso ? ['clave' => $edificio['clave'].'|p:'.$piso->nivel, 'id' => $piso->id, 'baja' => $piso->dado_de_baja_en !== null] : null;
        }

        return $this->lugar($edificio['clave'].'|p:'.(int) $nivel, fn () => $edificio['id'] ? Piso::where('edificio_id', $edificio['id'])->where('nivel', (int) $nivel)->first() : null);
    }

    private function ambiente(array $piso, string $nombre): ?array
    {
        $clave = $piso['clave'].'|a:'.$this->clave($nombre);

        return $this->lugar($clave, fn () => $piso['id'] ? Ambiente::where('piso_id', $piso['id'])->whereRaw('lower(nombre) = lower(?)', [$nombre])->first() : null);
    }

    private function lugar(string $clave, callable $buscar): ?array
    {
        if (array_key_exists($clave, $this->nuevos)) {
            return ['clave' => $clave, 'id' => $this->nuevos[$clave], 'baja' => false];
        }
        $lugar = $buscar();

        return $lugar ? ['clave' => $clave, 'id' => $lugar->id, 'baja' => $lugar->dado_de_baja_en !== null] : null;
    }

    /** El código es obligatorio y único (en la base y en el archivo). */
    private function validarCodigo(string $nivel, ?string $codigo, string $dueno, callable $existe, string $ambito = ''): array
    {
        $articulo = $nivel === 'sede' ? 'la nueva sede' : 'el nuevo edificio';
        if ($codigo === null) {
            return [["codigo_{$nivel}", "Indique el código de {$articulo}."]];
        }
        $clave = "{$nivel}|{$ambito}|".$this->clave($codigo);
        // En el archivo, el mismo código puede repetirse en las filas del mismo lugar.
        if ($existe() || (isset($this->codigos[$clave]) && $this->codigos[$clave] !== $this->clave($dueno))) {
            return [["codigo_{$nivel}", "El código «{$codigo}» ya lo usa otr".($nivel === 'sede' ? 'a sede' : 'o edificio').'.']];
        }
        $this->codigos[$clave] = $this->clave($dueno);

        return [];
    }

    /** Sin padre guardado (se crea en este archivo), basta el permiso que lo creó. */
    private function permisoEn(string $nivel, ?int $id, string $que): array
    {
        return $id === null || $this->usuario->tienePermisoEn('importacion.ejecutar', $nivel, $id)
            ? []
            : [[['edificios' => 'edificio', 'pisos' => 'piso', 'ambientes' => 'ambiente'][$que], "No tiene permiso para crear {$que} ahí."]];
    }

    private function filaDispositivo(int $fila, array $d): array
    {
        // Sin ubicación queda «por ubicar»: en almacén, sin nombre (lo pone la nomenclatura al ubicarlo).
        $porUbicar = $d['ubicacion'] === null;
        $errores = $this->faltantes($d, ['tipo' => 'Tipo', 'modelo' => 'Modelo', ...($porUbicar ? [] : ['estado' => 'Estado'])]);
        if ($errores) {
            return $this->error($errores);
        }

        $tipo = TipoDispositivo::with('atributos')->whereRaw('lower(nombre) = lower(?)', [$d['tipo']])->first();
        $modelo = $tipo ? ModeloDispositivo::query()
            ->where('tipo_dispositivo_id', $tipo->id)
            ->whereHas('fabricante', fn ($q) => $q->whereRaw("lower(fabricantes.nombre || ' ' || modelos_dispositivo.nombre) = lower(?)", [$d['modelo']]))
            ->first() : null;
        if (! $tipo) {
            $errores[] = ['tipo', "No existe el tipo «{$d['tipo']}»."];
        } elseif (! $modelo) {
            $errores[] = ['modelo', "No existe el modelo «{$d['modelo']}» de tipo {$tipo->nombre}: escríbalo como «Marca Modelo»."];
        } elseif ($obligatorios = $tipo->atributos->where('obligatorio', true)->pluck('etiqueta')->all()) {
            $errores[] = ['tipo', 'El tipo exige '.implode(', ', $obligatorios).': registre este equipo desde el formulario.'];
        }

        $estado = $d['estado'] === null ? null : $this->estado($d['estado']);
        if (! $estado && ! $porUbicar) {
            $errores[] = ['estado', 'Estado no válido: use En almacén, En uso, En mantenimiento o Averiado.'];
        } elseif ($porUbicar && ($d['estado'] !== null && $estado !== Dispositivo::EN_ALMACEN)) {
            $errores[] = ['estado', 'Sin ubicación el equipo queda En almacén: deje el estado vacío o indique En almacén.'];
        }
        $ambiente = $porUbicar ? null : $this->ubicacion($d['ubicacion']);
        if ($porUbicar) {
            if (! $this->usuario->tienePermiso('importacion.ejecutar')) {
                $errores[] = ['ubicacion', 'No tiene permiso para importar equipos por ubicar.'];
            }
        } elseif (! $ambiente) {
            $errores[] = ['ubicacion', "No existe la ubicación «{$d['ubicacion']}»: escríbala como Sede / Edificio / Piso / Ambiente o agréguela en la hoja Estructura."];
        } elseif ($ambiente['baja']) {
            $errores[] = ['ubicacion', 'La ubicación está dada de baja.'];
        } elseif ($ambiente['id'] && ! $this->usuario->tienePermisoEn('importacion.ejecutar', Ambiente::NIVEL, $ambiente['id'])) {
            $errores[] = ['ubicacion', 'No tiene permiso de importación en esa ubicación.'];
        }

        $datos = $this->datosPropios($d, $errores);
        if ($porUbicar) {
            $datos['nombre'] = null;
        }
        if ($tipo?->es_rack) {
            $capacidad = filter_var($d['capacidad_rack_u'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 60]]);
            if ($capacidad === false) {
                $errores[] = ['capacidad_rack_u', 'Indique la capacidad del rack, de 1 a 60 U.'];
            } else {
                $datos['capacidad_rack_u'] = $capacidad;
            }
        }

        $existente = $d['codigo_patrimonial'] === null ? null
            : Dispositivo::with('ambiente')->whereRaw('lower(codigo_patrimonial) = lower(?)', [$d['codigo_patrimonial']])->first();
        $errores = [...$errores, ...$this->unicidad($fila, $datos, $existente?->fabricante_id ?? $modelo?->fabricante_id, $existente)];
        if ($errores) {
            return $this->error($errores);
        }

        $descripcion = "{$modelo->fabricante->nombre} {$modelo->nombre} · ".($porUbicar ? 'por ubicar' : ($datos['nombre'] ?? 'nombre propuesto al guardar'));
        if ($existente) {
            return $this->conflicto($fila, $existente, $datos);
        }
        if ($this->aplicar) {
            if (! $porUbicar) {
                $datos['nombre'] ??= $this->nomenclatura->proponer($this->nomenclatura->objetivoDe($tipo), Ambiente::findOrFail($ambiente['id']), $tipo);
            }
            $nuevo = $this->dispositivos->registrar($datos + [
                'modelo_dispositivo_id' => $modelo->id, 'ambiente_id' => $ambiente['id'] ?? null, 'estado' => $estado ?? Dispositivo::EN_ALMACEN,
            ], $this->usuario);
            $descripcion = "{$nuevo->codigo_interno} · {$nuevo->nombre}";
        }

        return ['estado' => 'nuevo', 'mensajes' => [$descripcion], 'dispositivo' => isset($nuevo) ? $nuevo->only('id', 'codigo_interno', 'nombre') : null];
    }

    /** El código patrimonial ya existe: se mantiene o se actualizan los datos propios que trae la fila. No lo mueve ni cambia su estado. */
    private function conflicto(int $fila, Dispositivo $existente, array $datos): array
    {
        if (! $this->usuario->tienePermisoEn('importacion.ejecutar', Ambiente::NIVEL, $existente->ambiente_id)) {
            return $this->error([['codigo_patrimonial', 'El código patrimonial ya lo tiene un dispositivo de un ámbito donde no tiene permiso.']]);
        }

        $texto = fn (mixed $v) => $v instanceof DateTimeInterface ? $v->format('Y-m-d') : $v;
        $cambios = [];
        foreach ($existente->estaDadoDeBaja() ? [] : ['nombre', 'numero_serie', 'direccion_mac', 'fecha_adquisicion', 'proveedor', 'garantia_hasta'] as $campo) {
            $antes = $texto($existente->{$campo});
            if (($datos[$campo] ?? null) !== null && $datos[$campo] !== $antes) {
                $cambios[$campo] = ['columna' => LectorPlanilla::DISPOSITIVOS[$campo], 'antes' => $antes, 'despues' => $datos[$campo]];
            }
        }
        $decision = $cambios !== [] && ($this->decisiones[$fila] ?? 'omitir') === 'actualizar' ? 'actualizar' : 'omitir';
        $registrado = [...$existente->only('id', 'codigo_interno', 'nombre'), 'ubicacion' => $existente->ambiente?->nombre];
        if ($this->aplicar && $decision === 'actualizar') {
            $existente->fill(array_map(fn (array $c) => $c['despues'], $cambios));
            $existente->version_bloqueo++;
            $existente->save();
        }

        return [
            'estado' => 'conflicto',
            'decision' => $decision,
            'mensajes' => [$existente->estaDadoDeBaja()
                ? "{$existente->codigo_interno} está dado de baja y no se modifica."
                : "El código patrimonial ya lo tiene {$registrado['codigo_interno']} ({$registrado['nombre']})."],
            'dispositivo' => $registrado,
            'cambios' => array_values($cambios),
        ];
    }

    /** Datos propios con su formato; los errores se agregan a la lista. */
    private function datosPropios(array $d, array &$errores): array
    {
        $datos = array_intersect_key($d, array_flip(['nombre', 'codigo_patrimonial', 'numero_serie', 'proveedor', 'fecha_adquisicion', 'garantia_hasta']));
        foreach (['nombre' => 80, 'codigo_patrimonial' => 50, 'numero_serie' => 100, 'proveedor' => 150] as $campo => $maximo) {
            if (mb_strlen($datos[$campo] ?? '') > $maximo) {
                $errores[] = [$campo, LectorPlanilla::DISPOSITIVOS[$campo]." admite hasta {$maximo} caracteres."];
            }
        }
        $datos['direccion_mac'] = null;
        if ($d['direccion_mac'] !== null) {
            $datos['direccion_mac'] = Mac::normalizar($d['direccion_mac']);
            if ($datos['direccion_mac'] === null) {
                $errores[] = ['direccion_mac', "MAC no válida: «{$d['direccion_mac']}»."];
            }
        }
        foreach (LectorPlanilla::FECHAS as $campo) {
            if ($datos[$campo] !== null) {
                $fecha = $this->fecha($datos[$campo]);
                if ($fecha) {
                    $datos[$campo] = $fecha;
                } else {
                    $datos[$campo] = null;
                    $errores[] = [$campo, LectorPlanilla::DISPOSITIVOS[$campo].' no es una fecha válida (use DD/MM/AAAA).'];
                }
            }
        }
        if ($datos['fecha_adquisicion'] !== null && $datos['fecha_adquisicion'] > now()->toDateString()) {
            $errores[] = ['fecha_adquisicion', 'La fecha de adquisición no puede ser futura.'];
        }
        if ($datos['fecha_adquisicion'] !== null && $datos['garantia_hasta'] !== null && $datos['garantia_hasta'] < $datos['fecha_adquisicion']) {
            $errores[] = ['garantia_hasta', 'La garantía no puede vencer antes de la adquisición.'];
        }

        return $datos;
    }

    /** Nombre, serie por marca y MAC únicos en la base (salvo el propio) y en el archivo (RN-41, RN-42). */
    private function unicidad(int $fila, array $datos, ?int $fabricanteId, ?Dispositivo $propio): array
    {
        $errores = [];
        foreach (['nombre' => 'El nombre', 'numero_serie' => 'La serie', 'direccion_mac' => 'La MAC', 'codigo_patrimonial' => 'El código patrimonial'] as $campo => $etiqueta) {
            $valor = $datos[$campo] ?? null;
            if ($valor === null) {
                continue;
            }
            $clave = $campo.'|'.($campo === 'numero_serie' ? $fabricanteId : '').'|'.mb_strtolower($valor);
            if (isset($this->vistos[$clave])) {
                $errores[] = [$campo, "{$etiqueta} se repite en la fila {$this->vistos[$clave]}."];

                continue;
            }
            $this->vistos[$clave] = $fila;
            if ($campo === 'codigo_patrimonial') {
                continue;
            }
            $otro = $campo === 'direccion_mac' ? Mac::duenio($valor, $propio?->id) : Dispositivo::query()
                ->whereRaw("lower({$campo}::text) = lower(?)", [$valor])
                ->when($campo === 'numero_serie', fn ($q) => $q->where('fabricante_id', $fabricanteId))
                ->when($propio, fn ($q) => $q->whereKeyNot($propio->id))
                ->first(['codigo_interno', 'nombre']);
            if ($otro) {
                $errores[] = [$campo, "{$etiqueta} ya lo tiene {$otro->codigo_interno} ({$otro->nombre})."];
            }
        }

        return $errores;
    }

    /** "Sede / Edificio / Piso / Ambiente" */
    private function ubicacion(string $ruta): ?array
    {
        $partes = array_map('trim', explode('/', $ruta));
        if (count($partes) !== 4 || in_array('', $partes, true)) {
            return null;
        }
        [$sede, $edificio, $piso, $ambiente] = $partes;
        $s = $this->sede($sede);
        $e = $s ? $this->edificio($s, $edificio) : null;
        $p = $e ? $this->piso($e, $piso, null) : null;

        return $p ? $this->ambiente($p, $ambiente) : null;
    }

    private function estado(string $texto): ?string
    {
        $buscado = $this->clave(str_replace('_', ' ', $texto));
        foreach (Dispositivo::ESTADOS_ALTA as $estado) {
            if ($this->clave(Dispositivo::ETIQUETAS_ESTADO[$estado]) === $buscado) {
                return $estado;
            }
        }

        return null;
    }

    private function fecha(string $texto): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $formato) {
            $fecha = DateTimeImmutable::createFromFormat("!{$formato}", $texto);
            if ($fecha && $fecha->format($formato) === $texto) {
                return $fecha->format('Y-m-d');
            }
        }

        return null;
    }

    private function faltantes(array $d, array $campos): array
    {
        return array_values(array_map(fn ($campo) => [$campo, "Falta «{$campos[$campo]}»."], array_filter(array_keys($campos), fn ($campo) => $d[$campo] === null)));
    }

    /** @param  list<array{string, string}>  $errores  campo de la planilla y qué corregir */
    private function error(array $errores): array
    {
        $columnas = LectorPlanilla::ESTRUCTURA + LectorPlanilla::DISPOSITIVOS;

        return ['estado' => 'error', 'mensajes' => array_column($errores, 1), 'correcciones' => array_map(
            fn (array $e) => ['campo' => $e[0], 'columna' => $columnas[$e[0]], 'texto' => $e[1]], $errores,
        )];
    }

    /** Sin mayúsculas, tildes ni espacios de más. */
    private function clave(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->squish()->value();
    }
}
