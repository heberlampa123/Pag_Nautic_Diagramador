import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { useDevolverAlmacen } from '@/funcionalidades/dispositivos/hooks'
import { mensajeError } from '@/funcionalidades/seguridad/errores'

export interface EquipoAQuitar {
  id: number
  nombre: string
}

/** Quita un equipo mal colocado: vuelve al almacén, desde donde se puede ubicar de nuevo en el lugar correcto. */
export function DialogoQuitarEquipo({
  equipo,
  alCerrar,
  alQuitado,
}: {
  equipo: EquipoAQuitar | null
  alCerrar: () => void
  alQuitado?: () => void
}) {
  const [motivo, setMotivo] = useState('')
  const devolver = useDevolverAlmacen()
  useEffect(() => setMotivo(''), [equipo])

  function confirmar() {
    if (!equipo) return
    devolver.mutate(
      { id: equipo.id, motivo: motivo.trim() || null },
      {
        onSuccess: (d) => {
          toast.success(`${equipo.nombre} volvió al almacén como ${d.codigo_interno}.`)
          alCerrar()
          alQuitado?.()
        },
        onError: (e) => toast.error(mensajeError(e)),
      },
    )
  }

  return (
    <Dialog open={!!equipo} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Quitar «{equipo?.nombre}»</DialogTitle>
          <DialogDescription>
            Vuelve al almacén y podrá ubicarlo en otro lugar desde «Equipos». Si tiene cables, se desconectan; también pierde su IP manual y queda
            sin custodio. No se borra: su historial se conserva.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <Label htmlFor="motivo-quitar-equipo">Motivo (opcional)</Label>
          <Textarea
            id="motivo-quitar-equipo"
            placeholder="Ej.: se colocó en el piso equivocado"
            value={motivo}
            onChange={(e) => setMotivo(e.target.value)}
          />
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={alCerrar}>
            Cancelar
          </Button>
          <Button variant="destructive" disabled={devolver.isPending} onClick={confirmar}>
            Quitar equipo
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
