import { useEffect, useState } from 'react'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'

export interface Traslado {
  nodoId: string
  dispositivo: string
  destino: string
}

interface Props {
  traslado: Traslado | null
  guardando: boolean
  error: string | null
  alConfirmar: (motivo: string) => void
  alCancelar: () => void
}

/** Llevar un equipo a otro ambiente en el plano es un cambio de ubicación con motivo (RN-26). */
export function DialogoTraslado({ traslado, guardando, error, alConfirmar, alCancelar }: Props) {
  const [motivo, setMotivo] = useState('')
  useEffect(() => setMotivo(''), [traslado])

  return (
    <Dialog open={!!traslado} onOpenChange={(abierto) => !abierto && alCancelar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Cambiar de ubicación</DialogTitle>
          <DialogDescription>
            {traslado?.dispositivo} pasará a «{traslado?.destino}». Queda en el historial del dispositivo.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <Label htmlFor="motivo-traslado">Motivo</Label>
          <Textarea id="motivo-traslado" autoFocus value={motivo} aria-invalid={!!error} onChange={(e) => setMotivo(e.target.value)} />
          {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={alCancelar}>
            Cancelar
          </Button>
          <Button disabled={guardando} onClick={() => alConfirmar(motivo)}>
            Cambiar ubicación
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
