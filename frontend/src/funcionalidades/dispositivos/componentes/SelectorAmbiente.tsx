import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { useLugares } from '@/funcionalidades/infraestructura/hooks'
import type { Lugar } from '@/funcionalidades/infraestructura/tipos'

interface Props {
  ambienteId: number | null
  alCambiar: (ambienteId: number | null) => void
  error?: string
  /** Falso: ofrece todos los ambientes vigentes y el servidor verifica el permiso (traslados). */
  soloRegistrables?: boolean
  /** Solo ambientes de este edificio: no se eligen sede ni edificio. */
  edificioId?: number
}

const opciones = (lugares?: Lugar[]) => (lugares ?? []).map((l) => ({ value: String(l.id), label: l.nombre }))

/** Sede › Edificio › Piso › Ambiente; solo ofrece los ambientes donde el usuario puede registrar. */
export function SelectorAmbiente({ ambienteId, alCambiar, error, soloRegistrables = true, edificioId }: Props) {
  const [sede, setSede] = useState<number | null>(null)
  const [edificio, setEdificio] = useState<number | null>(edificioId ?? null)
  const [piso, setPiso] = useState<number | null>(null)
  const sedes = useLugares(null, false, !edificioId)
  const edificios = useLugares({ nivel: 'sede', id: sede ?? 0 }, false, !!sede)
  const pisos = useLugares({ nivel: 'edificio', id: edificio ?? 0 }, false, !!edificio)
  const ambientes = useLugares({ nivel: 'piso', id: piso ?? 0 }, false, !!piso)
  const permitidos = ambientes.data?.filter((a) => !soloRegistrables || a.puede_registrar)
  const sinPermitidos = !!piso && ambientes.isSuccess && !ambientes.isPlaceholderData && permitidos?.length === 0

  const valor = (id: number | null) => (id ? String(id) : null)

  return (
    <>
      {!edificioId && (
        <>
          <CampoSeleccion
            id="sede"
            etiqueta="Sede"
            items={opciones(sedes.data)}
            valor={valor(sede)}
            alCambiar={(v) => {
              setSede(Number(v))
              setEdificio(null)
              setPiso(null)
              alCambiar(null)
            }}
          />
          <CampoSeleccion
            id="edificio"
            etiqueta="Edificio"
            items={sede ? opciones(edificios.data) : []}
            valor={valor(edificio)}
            deshabilitado={!sede || edificios.isPlaceholderData}
            alCambiar={(v) => {
              setEdificio(Number(v))
              setPiso(null)
              alCambiar(null)
            }}
          />
        </>
      )}
      <CampoSeleccion
        id="piso"
        etiqueta="Piso"
        items={edificio ? opciones(pisos.data) : []}
        valor={valor(piso)}
        deshabilitado={!edificio || pisos.isPlaceholderData}
        alCambiar={(v) => {
          setPiso(Number(v))
          alCambiar(null)
        }}
      />
      <CampoSeleccion
        id="ambiente"
        etiqueta="Ambiente"
        items={piso ? opciones(permitidos) : []}
        valor={valor(ambienteId)}
        deshabilitado={!piso || ambientes.isPlaceholderData || sinPermitidos}
        alCambiar={(v) => alCambiar(Number(v))}
        error={error ?? (sinPermitidos ? 'No tiene permiso para registrar en los ambientes de este piso.' : undefined)}
      />
    </>
  )
}
