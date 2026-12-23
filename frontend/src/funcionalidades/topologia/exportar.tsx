import { useEffect, useMemo, useState, useSyncExternalStore } from 'react'
import { getNodesBounds, useReactFlow } from '@xyflow/react'
import { toPng } from 'html-to-image'
import { toast } from 'sonner'

/**
 * Exportar a PNG el diagrama que está en pantalla. Cada vista (diagramas de React Flow, edificio y cableado
 * vertical) registra cómo generar su imagen; el botón «Exportar PNG» de la página usa la que esté abierta.
 */
type Exportador = (nombre: string) => Promise<void>

let actual: Exportador | null = null
const oyentes = new Set<() => void>()
const avisar = () => oyentes.forEach((o) => o())

export function useRegistrarExportador(exportador: Exportador | null) {
  useEffect(() => {
    if (!exportador) return
    actual = exportador
    avisar()
    return () => {
      if (actual === exportador) {
        actual = null
        avisar()
      }
    }
  }, [exportador])
}

/** Hay un diagrama que se puede exportar. */
export const useHayExportador = () =>
  useSyncExternalStore(
    (o) => {
      oyentes.add(o)
      return () => oyentes.delete(o)
    },
    () => actual !== null,
  )

export async function exportarActual(nombre: string) {
  if (!actual) return
  try {
    await actual(nombre.replace(/[\/:*?"<>|]+/g, '-'))
  } catch {
    toast.error('No se pudo generar la imagen.')
  }
}

export function descargar(url: string, nombre: string) {
  const a = document.createElement('a')
  a.href = url
  a.download = /\.(png|svg)$/.test(nombre) ? nombre : `${nombre}.png`
  a.click()
}

/** Color de fondo de la página (claro u oscuro), para que la imagen no quede transparente. */
export const fondoPagina = () => getComputedStyle(document.body).backgroundColor || '#ffffff'

const MARGEN = 60
const LADO_MAXIMO = 8000

/**
 * Dentro de un diagrama de React Flow: registra su exportación. La imagen incluye todos los equipos y cables
 * (no solo lo que se ve), sin los controles, el minimapa ni los puntos para doblar cables.
 */
export function ExportarDiagrama() {
  const { getNodes } = useReactFlow()
  // Un marcador oculto dentro del diagrama ubica su contenedor (.react-flow).
  const [marca, setMarca] = useState<HTMLSpanElement | null>(null)
  const dom = marca?.closest<HTMLElement>('.react-flow') ?? null
  const exportador = useMemo<Exportador | null>(
    () =>
      dom
      ? async (nombre: string) => {
          const vista = dom.querySelector<HTMLElement>('.react-flow__viewport')
          if (!vista) return
          const caja = getNodesBounds(getNodes())
          const ancho = caja.width + 2 * MARGEN
          const alto = caja.height + 2 * MARGEN
          // Diagramas muy grandes: se reduce la resolución para no pasar el límite del lienzo del navegador.
          const resolucion = Math.min(2, LADO_MAXIMO / Math.max(ancho, alto))
          const url = await toPng(vista, {
            backgroundColor: fondoPagina(),
            width: ancho,
            height: alto,
            pixelRatio: resolucion,
            style: { width: `${ancho}px`, height: `${alto}px`, transform: `translate(${MARGEN - caja.x}px, ${MARGEN - caja.y}px) scale(1)` },
            filter: (n) => !(n instanceof Element && n.hasAttribute('data-no-exportar')),
          })
          descargar(url, nombre)
        }
      : null,
    [dom, getNodes],
  )
  useRegistrarExportador(exportador)
  return <span ref={setMarca} hidden data-no-exportar />
}
