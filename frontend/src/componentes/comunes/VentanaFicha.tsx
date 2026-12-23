import type { ReactNode } from 'react'
import { Dialog, DialogContent, DialogTitle } from '@/componentes/ui/dialog'

interface Props {
  /** Para lectores de pantalla. */
  titulo: string
  /** Falso: oculta sin perder su pestaña, mientras se ve otra ventana. */
  abierta?: boolean
  alCerrar: () => void
  cabecera: ReactNode
  children: ReactNode
  encima?: ReactNode
}

/** Ventana de detalles sobre la pantalla actual: cabecera con pestañas y contenido que se desplaza. */
export function VentanaFicha({ titulo, abierta = true, alCerrar, cabecera, children, encima }: Props) {
  return (
    <Dialog open={abierta} onOpenChange={(abierto) => !abierto && alCerrar()}>
      {/* Alto fijo: la ventana no salta al cambiar de pestaña. Con otra ventana encima, esta se oscurece. */}
      <DialogContent
        showCloseButton={false}
        className="h-[min(90vh,36rem)] grid-rows-[auto_minmax(0,1fr)] gap-0 overflow-hidden bg-background p-0 transition-[filter] data-nested-dialog-open:brightness-60 sm:max-w-3xl"
      >
        <DialogTitle className="sr-only">{titulo}</DialogTitle>
        {cabecera}
        <div className="min-h-0 overflow-x-hidden overflow-y-auto p-4">{children}</div>
        {encima}
      </DialogContent>
    </Dialog>
  )
}
