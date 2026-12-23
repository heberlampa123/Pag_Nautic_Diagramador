import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { useLugares } from '../hooks'

export interface Lugar {
  sede_id?: number | null
  edificio_id?: number | null
  piso_id?: number | null
  ambiente_id?: number | null
}

export const SIN_LUGAR: Required<Lugar> = { sede_id: null, edificio_id: null, piso_id: null, ambiente_id: null }

const TODOS = '0'
const opciones = (lista?: { id: number; nombre: string }[], todos = 'Todos') => [
  { value: TODOS, label: todos },
  ...(lista ?? []).map((x) => ({ value: String(x.id), label: x.nombre })),
]
const elegido = (v: string) => (v === TODOS ? null : Number(v))

/** Sede, edificio, piso y ambiente: cada uno habilita el siguiente. */
export function FiltrosLugar({ valor, alCambiar }: { valor: Lugar; alCambiar: (lugar: Lugar) => void }) {
  const { sede_id, edificio_id, piso_id, ambiente_id } = valor
  const sedes = useLugares(null, false)
  const edificios = useLugares({ nivel: 'sede', id: sede_id ?? 0 }, false, !!sede_id)
  const pisos = useLugares({ nivel: 'edificio', id: edificio_id ?? 0 }, false, !!edificio_id)
  const ambientes = useLugares({ nivel: 'piso', id: piso_id ?? 0 }, false, !!piso_id)
  return (
    <div className="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <CampoSeleccion
        id="f-sede"
        etiqueta="Sede"
        items={opciones(sedes.data, 'Todas')}
        valor={String(sede_id ?? TODOS)}
        alCambiar={(v) => alCambiar({ ...SIN_LUGAR, sede_id: elegido(v) })}
      />
      <CampoSeleccion
        id="f-edificio"
        etiqueta="Edificio"
        items={opciones(sede_id ? edificios.data : undefined)}
        valor={String(edificio_id ?? TODOS)}
        deshabilitado={!sede_id}
        alCambiar={(v) => alCambiar({ edificio_id: elegido(v), piso_id: null, ambiente_id: null })}
      />
      <CampoSeleccion
        id="f-piso"
        etiqueta="Piso"
        items={opciones(edificio_id ? pisos.data : undefined)}
        valor={String(piso_id ?? TODOS)}
        deshabilitado={!edificio_id}
        alCambiar={(v) => alCambiar({ piso_id: elegido(v), ambiente_id: null })}
      />
      <CampoSeleccion
        id="f-ambiente"
        etiqueta="Ambiente"
        items={opciones(piso_id ? ambientes.data : undefined)}
        valor={String(ambiente_id ?? TODOS)}
        deshabilitado={!piso_id}
        alCambiar={(v) => alCambiar({ ambiente_id: elegido(v) })}
      />
    </div>
  )
}
