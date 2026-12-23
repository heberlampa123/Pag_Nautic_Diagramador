import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { useDesconectar } from '@/funcionalidades/conexiones/hooks'
import { mensajeError } from '@/funcionalidades/seguridad/errores'

export interface ConexionAQuitar {
  /** «SW-01 ↔ PC-02». */
  titulo: string
  /** Cables del enlace: más de uno si pasa por un patch panel (que no se dibuja). */
  cables: number[]
}

/** Confirma y desconecta los cables de un enlace del diagrama; quedan en el historial con su motivo (RN-31). */
export function DialogoQuitarConexion({ conexion, alCerrar }: { conexion: ConexionAQuitar | null; alCerrar: () => void }) {
  const [motivo, setMotivo] = useState('')
  const desconexion = useDesconectar()
  useEffect(() => setMotivo(''), [conexion])

  async function confirmar() {
    try {
      for (const id of conexion!.cables) await desconexion.mutateAsync({ id, motivo: motivo.trim() || null })
      toast.success(`Conexión ${conexion!.titulo} quitada. Queda en el historial.`)
      alCerrar()
    } catch (e) {
      toast.error(mensajeError(e))
    }
  }

  return (
    <Dialog open={!!conexion} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Quitar conexión</DialogTitle>
          <DialogDescription>
            {conexion?.titulo}
            {conexion && conexion.cables.length > 1 && ` (${conexion.cables.length} cables, pasa por un panel)`}. Los puertos quedan libres.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <Label htmlFor="motivo-quitar">Motivo (opcional)</Label>
          <Textarea id="motivo-quitar" value={motivo} onChange={(e) => setMotivo(e.target.value)} />
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={alCerrar}>
            Cancelar
          </Button>
          <Button variant="destructive" disabled={desconexion.isPending} onClick={() => void confirmar()}>
            Quitar conexión
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
