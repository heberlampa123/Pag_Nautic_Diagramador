import { useRef, useState } from 'react'
import { FileText, Paperclip, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { Button } from '@/componentes/ui/button'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { abrirPdf } from '../api'
import { useEliminarAdjunto, useSubirAdjunto } from '../hooks'
import type { Adjunto } from '../tipos'
import { ImagenAdjunto, VisorImagenes } from './VisorImagenes'

const MAXIMO = 5
const TAMANO = 5 * 1024 * 1024
const ACEPTA = 'image/jpeg,image/png,image/webp,application/pdf'

const tamano = (bytes: number) => (bytes < 1024 * 1024 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`)

interface Props {
  dispositivoId: number
  /** Sin mantenimiento: archivos del dispositivo. */
  mantenimientoId?: number | null
  adjuntos: Adjunto[]
  puedeModificar: boolean
  /** Con título, el botón va a su derecha. */
  titulo?: string
}

/** Hasta 5 imágenes o PDF de hasta 5 MB (RF-49): la imagen se ve en grande aquí mismo y el PDF, en otra pestaña. */
export function ListaAdjuntos({ dispositivoId, mantenimientoId = null, adjuntos, puedeModificar, titulo }: Props) {
  const entrada = useRef<HTMLInputElement>(null)
  const subida = useSubirAdjunto()
  const eliminacion = useEliminarAdjunto()
  const [viendo, setViendo] = useState<Adjunto | null>(null)
  const imagenes = adjuntos.filter((a) => a.tipo_mime.startsWith('image/'))

  function subir(archivos: FileList | null) {
    const archivo = archivos?.[0]
    if (entrada.current) entrada.current.value = ''
    if (!archivo) return
    // El servidor vuelve a verificarlo; así no se sube en vano.
    if (archivo.size > TAMANO) {
      toast.error('El archivo no puede pasar de 5 MB.')
      return
    }
    subida.mutate(
      { id: dispositivoId, mantenimientoId, archivo },
      { onSuccess: (a) => toast.success(`«${a.nombre}» adjuntado.`), onError: (e) => toast.error(mensajeError(e)) },
    )
  }

  const boton = puedeModificar && adjuntos.length < MAXIMO && (
    <>
      <input ref={entrada} type="file" accept={ACEPTA} className="hidden" onChange={(e) => subir(e.target.files)} />
      <Button type="button" variant="outline" size="sm" disabled={subida.isPending} onClick={() => entrada.current?.click()}>
        <Paperclip /> {subida.isPending ? 'Subiendo…' : titulo ? 'Adjuntar' : 'Adjuntar imagen o PDF'}
      </Button>
    </>
  )

  return (
    <div className="grid grid-cols-1 gap-2">
      {titulo && (
        <div className="flex min-h-7 items-center justify-between gap-2">
          <h3 className="text-sm font-semibold">{titulo}</h3>
          {boton}
        </div>
      )}
      {adjuntos.length === 0 && (
        <p className="text-sm text-muted-foreground">
          Sin archivos adjuntos.{titulo && puedeModificar && ` Puede subir hasta ${MAXIMO} imágenes o PDF de 5 MB cada uno.`}
        </p>
      )}
      <ul className="grid grid-cols-1 gap-1">
        {adjuntos.map((a) => {
          const esImagen = a.tipo_mime.startsWith('image/')
          return (
            <li key={a.id} className="flex items-center gap-2 text-sm">
              <button
                type="button"
                title={esImagen ? 'Ver imagen' : 'Abrir en otra pestaña'}
                className="group flex min-w-0 flex-1 items-center gap-2.5 rounded-md text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                onClick={() => (esImagen ? setViendo(a) : abrirPdf(a).catch((e) => toast.error(mensajeError(e))))}
              >
                <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted/50" aria-hidden>
                  {esImagen ? <ImagenAdjunto adjunto={a} className="size-full object-cover" /> : <FileText className="size-4 text-muted-foreground" />}
                </span>
                <span className="truncate group-hover:underline">{a.nombre}</span>
                <span className="shrink-0 text-muted-foreground">{tamano(a.tamano_bytes)}</span>
              </button>
              {puedeModificar && (
                <Confirmacion
                  disparador={<Button variant="ghost" size="icon-sm" aria-label={`Eliminar ${a.nombre}`} disabled={eliminacion.isPending} />}
                  titulo="Eliminar archivo"
                  descripcion={`«${a.nombre}» se borrará y no se podrá recuperar.`}
                  confirmar="Eliminar"
                  peligroso
                  alConfirmar={() =>
                    eliminacion.mutate(a.id, {
                      onSuccess: () => toast.success(`«${a.nombre}» eliminado.`),
                      onError: (e) => toast.error(mensajeError(e)),
                    })
                  }
                >
                  <Trash2 />
                </Confirmacion>
              )}
            </li>
          )
        })}
      </ul>
      {viendo && <VisorImagenes imagenes={imagenes} actual={viendo} alCambiar={setViendo} alCerrar={() => setViendo(null)} />}
      {!titulo && boton && (
        <div>
          {boton}
          <span className="mt-1 block text-[11px] text-muted-foreground">
            {adjuntos.length} de {MAXIMO}, hasta 5 MB cada uno
          </span>
        </div>
      )}
    </div>
  )
}
