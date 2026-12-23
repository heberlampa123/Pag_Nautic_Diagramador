import { contar } from '@/lib/textos'
import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { useLugares } from '@/funcionalidades/infraestructura/hooks'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { copiarPlano } from '../api'
import { useCambioPlano } from '../hooks'

interface Props {
  pisoId: number
  sedeId: number
  edificioId: number
  abierto: boolean
  alCambiarAbierto: (abierto: boolean) => void
}

const opciones = (lista?: { id: number; nombre: string }[]) => (lista ?? []).map((l) => ({ value: String(l.id), label: l.nombre }))

/** Aplica las posiciones y tamaños de los ambientes con el mismo nombre de otro piso (RF-07). */
export function DialogoCopiarPlano({ pisoId, sedeId, edificioId, abierto, alCambiarAbierto }: Props) {
  const [sede, setSede] = useState(sedeId)
  const [edificio, setEdificio] = useState<number | null>(edificioId)
  const [origen, setOrigen] = useState<number | null>(null)
  const sedes = useLugares(null, false)
  const edificios = useLugares({ nivel: 'sede', id: sede }, false, abierto)
  const pisos = useLugares({ nivel: 'edificio', id: edificio ?? 0 }, false, abierto && !!edificio)
  const copiar = useCambioPlano(pisoId, (id: number) => copiarPlano(pisoId, id))
  const error = copiar.error ? leerErrores(copiar.error) : null

  useEffect(() => {
    if (abierto) {
      setSede(sedeId)
      setEdificio(edificioId)
      setOrigen(null)
      copiar.reset()
    }
    // Solo al abrir.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto])

  return (
    <DialogoFormulario abierto={abierto} alCerrar={() => alCambiarAbierto(false)}>
      <Formulario
        id="form-copiar-plano"
        titulo="Copiar disposición de otro piso"
        descripcion="Los ambientes con el mismo nombre toman la posición y el tamaño que tienen en el otro piso. No se copian dispositivos."
        enviar="Copiar"
        deshabilitado={!origen || copiar.isPending}
        alEnviar={() =>
          copiar.mutate(origen!, {
            onSuccess: (r) => {
              toast.success(`Se acomodaron ${contar('copiados' in r ? Number(r.copiados) : 0, 'ambiente', 'ambientes')}.`)
              alCambiarAbierto(false)
            },
          })
        }
        alCerrar={() => alCambiarAbierto(false)}
      >
        <CampoSeleccion
          id="copiar-sede"
          etiqueta="Sede"
          items={opciones(sedes.data)}
          valor={String(sede)}
          alCambiar={(v) => {
            setSede(Number(v))
            setEdificio(null)
            setOrigen(null)
          }}
        />
        <CampoSeleccion
          id="copiar-edificio"
          etiqueta="Edificio"
          items={opciones(edificios.data)}
          valor={edificio ? String(edificio) : null}
          alCambiar={(v) => {
            setEdificio(Number(v))
            setOrigen(null)
          }}
        />
        <CampoSeleccion
          id="copiar-piso"
          etiqueta="Piso"
          items={opciones(pisos.data?.filter((p) => p.id !== pisoId))}
          valor={origen ? String(origen) : null}
          deshabilitado={!edificio}
          error={error?.campos.piso_id ?? error?.general ?? undefined}
          alCambiar={(v) => setOrigen(Number(v))}
        />
      </Formulario>
    </DialogoFormulario>
  )
}
