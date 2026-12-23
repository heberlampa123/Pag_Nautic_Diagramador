import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { COLORES_CABLE } from '../colores'
import { useColorearCables, type CableConColor } from '../hooks'
import { PaletaColores } from './PaletaColores'

export interface CableAColorear {
  /** «SW-01 ↔ PC-02». */
  titulo: string
  /** Más de uno si el enlace pasa por un patch panel. */
  cables: CableConColor[]
}

/** Anota el color real de un cable (por ejemplo, un patch cord rojo). */
export function DialogoColorCable({ cable, alCerrar, alAplicar }: { cable: CableAColorear | null; alCerrar: () => void; alAplicar?: () => void }) {
  const [color, setColor] = useState<string | null>(null)
  const colorear = useColorearCables()
  useEffect(() => setColor(cable?.cables.find((c) => c.color)?.color ?? null), [cable])

  const aplicar = (nuevo: string | null) =>
    colorear.mutate(
      { cables: cable!.cables, color: nuevo },
      {
        onSuccess: () => {
          toast.success(nuevo ? 'Color del cable guardado.' : 'El cable volvió al color de su tipo.')
          alAplicar?.()
          alCerrar()
        },
        onError: (e) => toast.error(mensajeError(e)),
      },
    )

  return (
    <Dialog open={!!cable} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Color del cable</DialogTitle>
          <DialogDescription>
            {cable?.titulo}
            {cable && cable.cables.length > 1 && ` · ${cable.cables.length} cables, pasa por un panel`}. Se ve al colorear por tipo de cable; por VLAN manda el color de la VLAN.
          </DialogDescription>
        </DialogHeader>
        <PaletaColores colores={COLORES_CABLE} valor={color} alElegir={setColor} />
        <DialogFooter>
          {cable?.cables.some((c) => c.color) && (
            <Button variant="outline" className="sm:mr-auto" disabled={colorear.isPending} onClick={() => aplicar(null)}>
              Volver al color del tipo
            </Button>
          )}
          <Button variant="outline" onClick={alCerrar}>
            Cancelar
          </Button>
          <Button disabled={!color || colorear.isPending} onClick={() => aplicar(color)}>
            Guardar
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
