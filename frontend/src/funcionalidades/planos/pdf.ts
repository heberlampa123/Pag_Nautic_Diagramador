import { GlobalWorkerOptions, getDocument } from 'pdfjs-dist'
import trabajador from 'pdfjs-dist/build/pdf.worker.min.mjs?url'

GlobalWorkerOptions.workerSrc = trabajador

/** Primera página de un PDF como imagen PNG de unos 2000 px de ancho (RF-07). */
export async function primeraPaginaComoPng(archivo: File): Promise<Blob> {
  const tarea = getDocument({ data: await archivo.arrayBuffer() })
  const documento = await tarea.promise
  try {
    const pagina = await documento.getPage(1)
    const base = pagina.getViewport({ scale: 1 })
    const vista = pagina.getViewport({ scale: Math.min(4, 2000 / base.width) })
    const lienzo = document.createElement('canvas')
    lienzo.width = Math.round(vista.width)
    lienzo.height = Math.round(vista.height)
    await pagina.render({ canvas: lienzo, viewport: vista }).promise
    return await new Promise<Blob>((resolver, rechazar) =>
      lienzo.toBlob((b) => (b ? resolver(b) : rechazar(new Error('No se pudo convertir el PDF.'))), 'image/png'),
    )
  } finally {
    await tarea.destroy()
  }
}
