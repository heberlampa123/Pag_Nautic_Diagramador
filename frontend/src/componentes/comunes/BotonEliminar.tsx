import { Trash2 } from 'lucide-react'
import type { UseMutationResult } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { Confirmacion } from './Confirmacion'

interface Props {
  id: number
  nombre: string
  /** Cuándo puede eliminarse. */
  descripcion: string
  eliminar: UseMutationResult<unknown, Error, number>
  alEliminar: () => void
}

/** Elimina lo que muestran los detalles; va junto a «Editar». */
export function BotonEliminar({ id, nombre, descripcion, eliminar, alEliminar }: Props) {
  return (
    <Confirmacion
      disparador={
        <Button variant="ghost" size="icon-sm" className="text-muted-foreground hover:text-destructive" title="Eliminar" aria-label={`Eliminar ${nombre}`} disabled={eliminar.isPending} />
      }
      titulo={`Eliminar «${nombre}»`}
      descripcion={descripcion}
      confirmar="Eliminar"
      peligroso
      alConfirmar={() =>
        eliminar.mutate(id, {
          onSuccess: () => {
            toast.success(`Se eliminó «${nombre}».`)
            alEliminar()
          },
          onError: (e) => toast.error(mensajeError(e)),
        })
      }
    >
      <Trash2 />
    </Confirmacion>
  )
}
