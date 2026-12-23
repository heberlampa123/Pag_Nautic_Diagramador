import { useState, type ReactElement, type ReactNode } from 'react'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from '@/componentes/ui/alert-dialog'

interface Props {
  /** Botón que abre la confirmación y su contenido. */
  disparador: ReactElement
  children: ReactNode
  titulo: string
  descripcion: string
  confirmar: string
  peligroso?: boolean
  alConfirmar: () => void
}

/** Pide confirmación antes de una acción importante. */
export function Confirmacion({ disparador, children, titulo, descripcion, confirmar, peligroso, alConfirmar }: Props) {
  const [abierto, setAbierto] = useState(false)

  return (
    <AlertDialog open={abierto} onOpenChange={setAbierto}>
      <AlertDialogTrigger render={disparador}>{children}</AlertDialogTrigger>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>{titulo}</AlertDialogTitle>
          <AlertDialogDescription>{descripcion}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Cancelar</AlertDialogCancel>
          <AlertDialogAction variant={peligroso ? 'destructive' : 'default'} onClick={() => {
              setAbierto(false)
              alConfirmar()
            }}
          >
            {confirmar}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
