import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Alert, AlertDescription } from '@/componentes/ui/alert'
import type { TipoAmbito } from '../../tipos'
import { useAmbitos } from '../hooks'

const TIPOS: { value: TipoAmbito; label: string }[] = [
  { value: 'institucion', label: 'Toda la institución' },
  { value: 'sede', label: 'Sede' },
  { value: 'edificio', label: 'Edificio' },
  { value: 'piso', label: 'Piso' },
  { value: 'ambiente', label: 'Ambiente' },
]

interface Props {
  tipo: TipoAmbito
  ambitoId: string | null
  alCambiar: (tipo: TipoAmbito, ambitoId: string | null) => void
  errores?: Record<string, string>
}

/** Tipo de ámbito y, salvo institución, el lugar concreto. */
export function SelectorAmbito({ tipo, ambitoId, alCambiar, errores }: Props) {
  const ambitos = useAmbitos(tipo)
  const opciones = (ambitos.data ?? []).map((a) => ({ value: String(a.id), label: a.nombre }))

  return (
    <>
      <CampoSeleccion
        id="ambito-tipo"
        etiqueta="Ámbito"
        items={TIPOS}
        valor={tipo}
        alCambiar={(v) => alCambiar(v as TipoAmbito, null)}
        error={errores?.ambito_tipo}
      />
      {tipo !== 'institucion' &&
        (ambitos.isSuccess && opciones.length === 0 ? (
          <Alert>
            <AlertDescription>
              No hay registros de este tipo. Las sedes, edificios, pisos y ambientes se registran en Infraestructura.
            </AlertDescription>
          </Alert>
        ) : (
          <CampoSeleccion
            id="ambito"
            etiqueta={TIPOS.find((t) => t.value === tipo)!.label}
            items={opciones}
            valor={ambitoId}
            alCambiar={(v) => alCambiar(tipo, v)}
            deshabilitado={ambitos.isPending}
            error={errores?.ambito_id}
          />
        ))}
    </>
  )
}
