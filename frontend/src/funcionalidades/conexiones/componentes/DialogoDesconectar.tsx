import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { useDesconectar } from '../hooks'
import { textoPuerto, type Conexion } from '../tipos'

interface Props {
  conexion: Conexion | null
  alCerrar: () => void
}

/** Confirma y deja la conexión en el historial con su motivo opcional (RF-38, RN-31). */
export function DialogoDesconectar({ conexion, alCerrar }: Props) {
  const [motivo, setMotivo] = useState('')
  const desconexion = useDesconectar()
  useEffect(() => setMotivo(''), [conexion])

  function confirmar() {
    desconexion.mutate(
      { id: conexion!.id, motivo: motivo.trim() || null },
      {
        onSuccess: () => {
          toast.success('Conexión desconectada. Queda en el historial.')
          alCerrar()
        },
        onError: (e) => toast.error(mensajeError(e)),
      },
    )
  }

  return (
    <Dialog open={!!conexion} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Desconectar</DialogTitle>
          <DialogDescription>
            {conexion &&
              `${conexion.propio.dispositivo.nombre} ${textoPuerto(conexion.propio)} ↔ ${conexion.otro.dispositivo.nombre} ${textoPuerto(conexion.otro)}. Los puertos quedan libres.`}
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <Label htmlFor="motivo-desconexion">Motivo (opcional)</Label>
          <Textarea id="motivo-desconexion" value={motivo} onChange={(e) => setMotivo(e.target.value)} />
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={alCerrar}>
            Cancelar
          </Button>
          <Button variant="destructive" disabled={desconexion.isPending} onClick={confirmar}>
            Desconectar
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
