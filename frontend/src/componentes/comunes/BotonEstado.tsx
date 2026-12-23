import type { ReactNode } from 'react'
import { ChevronDown } from 'lucide-react'
import { Confirmacion } from './Confirmacion'

interface Props {
  children: ReactNode
  estado: string
  /** Lo que hace: «Desactivar». */
  verbo: string
  nombre: string
  descripcion: string
  peligroso?: boolean
  deshabilitado?: boolean
  alConfirmar: () => void
}

/** Estado junto al nombre, en los detalles: se presiona para cambiarlo, con confirmación. */
export function BotonEstado({ children, estado, verbo, nombre, descripcion, peligroso, deshabilitado, alConfirmar }: Props) {
  return (
    <Confirmacion
      disparador={
        <button
          type="button"
          title="Cambiar estado"
          aria-label={`Estado: ${estado}. ${verbo}`}
          disabled={deshabilitado}
          className="flex items-center gap-0.5 rounded-full pr-1 text-muted-foreground outline-none transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50"
        />
      }
      titulo={`${verbo} «${nombre}»`}
      descripcion={descripcion}
      confirmar={verbo}
      peligroso={peligroso}
      alConfirmar={alConfirmar}
    >
      {children}
      <ChevronDown className="size-3.5" aria-hidden />
    </Confirmacion>
  )
}
