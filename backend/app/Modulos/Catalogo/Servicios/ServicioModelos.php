<?php

namespace App\Modulos\Catalogo\Servicios;

use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\PlantillaPuerto;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marcas, modelos y sus puertos (RF-09). Solo se elimina lo que no está en uso.
 * Los modelos por revisar se aprueban, corrigen o fusionan con otro (RF-50, RN-49).
 */
class ServicioModelos
{
    public function eliminarMarca(Fabricante $marca): void
    {
        if ($marca->modelos()->exists()) {
            $this->rechazar('marca', 'La marca tiene modelos registrados y no puede eliminarse.');
        }
        $marca->delete();
    }

    public function crear(array $datos, Usuario $autor, bool $porRevisar = false): ModeloDispositivo
    {
        return DB::transaction(function () use ($datos, $autor, $porRevisar) {
            $modelo = ModeloDispositivo::create(Arr::except($datos, 'puertos') + [
                'estado_revision' => $porRevisar ? ModeloDispositivo::POR_REVISAR : ModeloDispositivo::APROBADO,
                'creado_por' => $autor->id,
            ]);
            $this->guardarPuertos($modelo, $datos['puertos']);

            return $modelo;
        });
    }

    public function actualizar(ModeloDispositivo $modelo, array $datos): ModeloDispositivo
    {
        return DB::transaction(function () use ($modelo, $datos) {
            $modelo->fill(Arr::except($datos, 'puertos'));
            // Del tipo dependen los atributos y las caras de los dispositivos; de la marca, la unicidad de su serie (RN-41).
            foreach (['tipo_dispositivo_id' => 'el tipo', 'fabricante_id' => 'la marca'] as $campo => $que) {
                if ($modelo->isDirty($campo) && $this->tieneDispositivos($modelo)) {
                    $this->rechazar($campo, "No puede cambiarse {$que}: el modelo ya tiene dispositivos.");
                }
            }
            $modelo->save();
            $this->guardarPuertos($modelo, $datos['puertos']);

            return $modelo;
        });
    }

    public function aprobar(ModeloDispositivo $modelo): ModeloDispositivo
    {
        $modelo->update(['estado_revision' => ModeloDispositivo::APROBADO]);

        return $modelo;
    }

    /**
     * Pasa los dispositivos al modelo correcto, con su evento, y elimina el modelo por revisar (RN-49).
     * Sus puertos se rehacen con los del modelo correcto si ninguno está en uso; los ajustes de un puerto del mismo nombre se conservan.
     */
    public function fusionar(ModeloDispositivo $origen, ModeloDispositivo $destino, Usuario $autor): ModeloDispositivo
    {
        if (! $origen->estaPorRevisar()) {
            $this->rechazar('modelo', 'Solo se fusiona un modelo por revisar.');
        }
        if ($destino->is($origen)) {
            $this->rechazar('destino_id', 'Elija otro modelo.');
        }
        if ($destino->tipo_dispositivo_id !== $origen->tipo_dispositivo_id) {
            $this->rechazar('destino_id', 'El modelo correcto debe ser del mismo tipo.');
        }

        return DB::transaction(function () use ($origen, $destino, $autor) {
            $dispositivos = Dispositivo::where('modelo_dispositivo_id', $origen->id)->lockForUpdate()->get();
            $this->exigirSeriesLibres($dispositivos, $destino);
            $antes = ['id' => $origen->id, 'nombre' => "{$origen->fabricante->nombre} {$origen->nombre}"];
            $despues = ['id' => $destino->id, 'nombre' => "{$destino->fabricante->nombre} {$destino->nombre}"];

            foreach ($dispositivos as $dispositivo) {
                $dispositivo->forceFill(['modelo_dispositivo_id' => $destino->id, 'fabricante_id' => $destino->fabricante_id])->save();
                $this->rehacerPuertos($dispositivo, $destino);
                $dispositivo->eventos()->create([
                    'tipo_evento' => 'fusion_modelo',
                    'datos' => ['modelo_anterior' => $antes, 'modelo_nuevo' => $despues],
                    'realizado_por' => $autor->id,
                    'ocurrido_en' => now(),
                ]);
            }
            $origen->puertos()->get()->each->delete();
            $origen->delete();

            return $destino;
        });
    }

    /** Si cambia la marca, la serie de cada dispositivo no debe existir ya en la marca destino (RN-41). */
    private function exigirSeriesLibres($dispositivos, ModeloDispositivo $destino): void
    {
        $series = $dispositivos->pluck('numero_serie')->filter()->map(fn ($s) => mb_strtolower($s));
        if ($series->isEmpty() || $dispositivos->first()->fabricante_id === $destino->fabricante_id) {
            return;
        }
        $otro = Dispositivo::where('fabricante_id', $destino->fabricante_id)
            ->whereIn(DB::raw('lower(numero_serie)'), $series->all())
            ->first();
        if ($otro) {
            $this->rechazar('destino_id', "La serie {$otro->numero_serie} ya la tiene {$otro->codigo_interno} ({$otro->nombre}) en esa marca.");
        }
    }

    private function rehacerPuertos(Dispositivo $dispositivo, ModeloDispositivo $modelo): void
    {
        $actuales = $dispositivo->interfaces()->get();
        $ids = $actuales->pluck('id');
        $enUso = $actuales->contains(fn (Interfaz $i) => $i->clase !== 'fisica' || $i->modo_puerto !== null)
            || DB::table('extremos_conexion')->whereIn('interfaz_id', $ids)->exists()
            || DB::table('asignaciones_ip')->whereIn('interfaz_id', $ids)->exists()
            || DB::table('interfaz_vlan')->whereIn('interfaz_id', $ids)->exists();
        if ($enUso) {
            return;
        }
        $previas = $actuales->keyBy('nombre');
        Interfaz::whereIn('id', $ids)->delete();
        Interfaz::insert($modelo->puertos()->get()->map(fn (PlantillaPuerto $p) => [
            'dispositivo_id' => $dispositivo->id,
            'nombre' => $p->nombre,
            'clase' => 'fisica',
            'medio' => $p->medio,
            'posicion' => $p->posicion,
            'tiene_caras' => $p->tiene_caras,
            'transceptor' => in_array($p->medio, ['cobre', 'fibra'], true) ? $previas->get($p->nombre)?->transceptor : null,
            'habilitada' => $previas->get($p->nombre)?->habilitada ?? true,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
    }

    public function eliminar(ModeloDispositivo $modelo): void
    {
        if ($this->tieneDispositivos($modelo)) {
            $this->rechazar('modelo', 'El modelo tiene dispositivos registrados y no puede eliminarse.');
        }
        DB::transaction(function () use ($modelo) {
            // Uno por uno, para que la auditoría registre cada eliminación.
            $modelo->puertos()->get()->each->delete();
            $modelo->delete();
        });
    }

    /**
     * Deja los puertos del modelo tal como vienen, en ese orden. El nombre identifica al puerto.
     *
     * @param  array<int, array{nombre: string, medio: string}>  $puertos
     */
    private function guardarPuertos(ModeloDispositivo $modelo, array $puertos): void
    {
        ksort($puertos); // validated() puede devolverlos en otro orden
        $tieneCaras = $modelo->tipo()->value('es_pasivo');
        $actuales = $modelo->puertos()->get()->keyBy('nombre');

        // Sin except(): en una colección de modelos compara por id, no por nombre.
        $nombres = array_column($puertos, 'nombre');
        $actuales->reject(fn (PlantillaPuerto $p) => in_array($p->nombre, $nombres, true))->each->delete();

        foreach (array_values($puertos) as $i => $datos) {
            $valores = ['posicion' => $i + 1, 'medio' => $datos['medio'], 'tiene_caras' => $tieneCaras];
            $actual = $actuales->get($datos['nombre']);
            if ($actual) {
                $actual->update($valores);
            } else {
                $modelo->puertos()->create(['nombre' => $datos['nombre']] + $valores);
            }
        }
    }

    private function tieneDispositivos(ModeloDispositivo $modelo): bool
    {
        return DB::table('dispositivos')->where('modelo_dispositivo_id', $modelo->id)->exists();
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
