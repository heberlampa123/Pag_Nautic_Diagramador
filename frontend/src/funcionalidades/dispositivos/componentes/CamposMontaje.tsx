import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { useDispositivo, useRacks } from '../hooks'
import type { DatosMontaje } from '../tipos'
import { VistaRack } from './VistaRack'

const SIN_RACK = '0'

interface Props {
  ambienteId: number | null
  valor: DatosMontaje
  alCambiar: (cambio: Partial<DatosMontaje>) => void
  /** Altura del modelo; sin ella, la indica el técnico. */
  unidadesModelo: number | null
  /** Al mover un equipo ya montado. */
  dispositivoId?: number
  errores: Record<string, string>
}

/** Rack del mismo ambiente y posición U, eligiéndola en la vista del rack (RF-12). */
export function CamposMontaje({ ambienteId, valor, alCambiar, unidadesModelo, dispositivoId, errores }: Props) {
  const racks = useRacks(ambienteId)
  const rack = useDispositivo(valor.rack_id ?? 0)
  const unidades = unidadesModelo ?? valor.unidades_rack
  const numero = (v: string) => (v === '' ? null : Number(v))

  return (
    <div className="grid gap-3">
      <div className="grid items-start gap-3 sm:grid-cols-3">
        <CampoSeleccion
          id="rack"
          etiqueta="Rack o gabinete"
          items={[{ value: SIN_RACK, label: 'Sin montar' }, ...(racks.data ?? []).map((r) => ({ value: String(r.id), label: r.nombre }))]}
          valor={String(valor.rack_id ?? SIN_RACK)}
          alCambiar={(v) => alCambiar({ rack_id: v === SIN_RACK ? null : Number(v), posicion_rack_u: null })}
          deshabilitado={!ambienteId}
          error={errores.rack_id}
        />
        {valor.rack_id && (
          <>
            <CampoFormulario
              id="posicion_rack_u"
              etiqueta="Posición U inferior"
              type="number"
              min={1}
              value={valor.posicion_rack_u ?? ''}
              error={errores.posicion_rack_u}
              onChange={(e) => alCambiar({ posicion_rack_u: numero(e.target.value) })}
            />
            {unidadesModelo ? (
              <p className="text-sm text-muted-foreground sm:mt-7">Su modelo ocupa {unidadesModelo} U.</p>
            ) : (
              <CampoFormulario
                id="unidades_rack"
                etiqueta="Altura (U)"
                type="number"
                min={1}
                value={valor.unidades_rack ?? ''}
                error={errores.unidades_rack}
                onChange={(e) => alCambiar({ unidades_rack: numero(e.target.value) })}
              />
            )}
          </>
        )}
      </div>
      {ambienteId && racks.data?.length === 0 && <p className="text-sm text-muted-foreground">No hay racks ni gabinetes en este ambiente.</p>}
      {valor.rack_id && rack.data?.ocupacion && rack.data.capacidad_rack_u && (
        <div className="grid gap-2">
          <p className="text-sm text-muted-foreground">
            Pulse una U libre para montarlo desde ahí. Quedan {rack.data.ocupacion.u_libres} de {rack.data.capacidad_rack_u} U libres.
          </p>
          <div className="max-h-[28rem] overflow-y-auto">
            <VistaRack
              capacidad={rack.data.capacidad_rack_u}
              equipos={rack.data.ocupacion.equipos}
              excluirId={dispositivoId}
              seleccion={valor.posicion_rack_u ? { posicion: valor.posicion_rack_u, unidades: unidades ?? 1 } : null}
              alElegir={(posicion_rack_u) => alCambiar({ posicion_rack_u })}
            />
          </div>
        </div>
      )}
    </div>
  )
}
