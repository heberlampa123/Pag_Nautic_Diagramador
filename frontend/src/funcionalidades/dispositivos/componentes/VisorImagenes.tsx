import { useCallback, type KeyboardEvent } from 'react'
import { ChevronLeft, ChevronRight, Download, ImageOff } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogTitle } from '@/componentes/ui/dialog'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { descargarAdjunto } from '../api'
import { useArchivoAdjunto } from '../hooks'
import type { Adjunto } from '../tipos'

/** Imagen de un adjunto: se pide con la sesión, por eso no basta un enlace en `src`. */
export function ImagenAdjunto({ adjunto, className }: { adjunto: Adjunto; className?: string }) {
  const { data: archivo, isError } = useArchivoAdjunto(adjunto.id)
  const mostrar = useCallback(
    (img: HTMLImageElement | null) => {
      if (!img || !archivo) return
      const url = URL.createObjectURL(archivo)
      img.src = url
      return () => URL.revokeObjectURL(url)
    },
    [archivo],
  )

  if (isError) return <ImageOff className="size-4 text-muted-foreground" aria-label="No se pudo cargar la imagen" />
  if (!archivo) return <span className="size-full animate-pulse bg-muted" aria-label="Cargando imagen" />
  return <img ref={mostrar} alt={adjunto.nombre} className={className} />
}

interface Props {
  imagenes: Adjunto[]
  actual: Adjunto
  alCambiar: (adjunto: Adjunto) => void
  alCerrar: () => void
}

/** Foto en grande sobre la ventana del equipo; se pasa a la siguiente con los botones o las flechas del teclado. */
export function VisorImagenes({ imagenes, actual, alCambiar, alCerrar }: Props) {
  const indice = imagenes.findIndex((a) => a.id === actual.id)
  const varias = imagenes.length > 1
  const mover = (paso: number) => alCambiar(imagenes[(indice + paso + imagenes.length) % imagenes.length])

  function alPresionar(e: KeyboardEvent) {
    if (!varias || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return
    e.preventDefault()
    mover(e.key === 'ArrowLeft' ? -1 : 1)
  }

  return (
    <Dialog open onOpenChange={(abierto) => !abierto && alCerrar()}>
      <DialogContent className="h-[90vh] grid-rows-[auto_minmax(0,1fr)] sm:max-w-5xl" onKeyDown={alPresionar}>
        <div className="flex min-w-0 items-center gap-3 pr-8">
          <DialogTitle className="min-w-0 flex-1 truncate leading-normal">{actual.nombre}</DialogTitle>
          {varias && (
            <span className="shrink-0 text-muted-foreground">
              {indice + 1} de {imagenes.length}
            </span>
          )}
          <Button variant="outline" size="sm" onClick={() => descargarAdjunto(actual).catch((e) => toast.error(mensajeError(e)))}>
            <Download /> Descargar
          </Button>
        </div>
        <div className="relative flex min-h-0 items-center justify-center overflow-hidden rounded-lg bg-muted/50">
          <ImagenAdjunto key={actual.id} adjunto={actual} className="max-h-full max-w-full object-contain" />
          {varias && (
            <>
              <Button variant="outline" size="icon" className="absolute left-2 bg-card" aria-label="Imagen anterior" onClick={() => mover(-1)}>
                <ChevronLeft />
              </Button>
              <Button variant="outline" size="icon" className="absolute right-2 bg-card" aria-label="Imagen siguiente" onClick={() => mover(1)}>
                <ChevronRight />
              </Button>
            </>
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}
