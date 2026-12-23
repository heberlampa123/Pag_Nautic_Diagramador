import { useCallback, useEffect, useRef, useState } from 'react'
import { DIBUJO_VACIO, quitar, type Dibujo, type Punto } from './dibujo'

export type Herramienta = 'elegir' | 'exterior' | 'interior' | 'puerta' | 'ventana' | 'escalera' | 'borrar'

/** V y E son las mismas del puntero y de la goma en las topologías. */
export const TECLAS: Record<Herramienta, string> = {
  elegir: 'V',
  exterior: 'M',
  interior: 'I',
  puerta: 'P',
  ventana: 'N',
  escalera: 'S',
  borrar: 'E',
}

interface Historial {
  pasado: Dibujo[]
  actual: Dibujo
  futuro: Dibujo[]
}

const MAXIMO = 100
const inicial = (d: Dibujo | null): Historial => ({ pasado: [], actual: d ?? DIBUJO_VACIO, futuro: [] })

/** Borrador del dibujo mientras se edita: herramienta, elemento elegido, historial propio y atajos de teclado. */
export function useEditorDibujo() {
  /** Versión del dibujo sobre la que se empezó; `null` si no se está dibujando. */
  const [version, setVersion] = useState<number | null>(null)
  const [historial, setHistorial] = useState<Historial>(() => inicial(null))
  const [herramienta, setHerramienta] = useState<Herramienta>('elegir')
  const [elegido, setElegido] = useState<number | null>(null)
  /** Un cambio que se está mirando sin haberlo elegido todavía. */
  const [prueba, setPrueba] = useState<Dibujo | null>(null)
  /** Punta de la que sale el próximo muro, y dónde empezó la serie: al volver a ella, se cierra. */
  const [serie, setSerie] = useState<{ inicio: Punto; ultimo: Punto } | null>(null)
  const activo = version !== null

  const empezar = useCallback((dibujo: Dibujo | null, v: number) => {
    setHistorial(inicial(dibujo))
    setHerramienta(dibujo ? 'elegir' : 'exterior')
    setElegido(null)
    setSerie(null)
    setVersion(v)
  }, [])
  const terminar = useCallback(() => {
    setVersion(null)
    setSerie(null)
    setElegido(null)
  }, [])

  const cambiar = useCallback((f: (d: Dibujo) => Dibujo) => {
    setHistorial((h) => {
      const nuevo = f(h.actual)
      return nuevo === h.actual ? h : { pasado: [...h.pasado.slice(-(MAXIMO - 1)), h.actual], actual: nuevo, futuro: [] }
    })
  }, [])
  const deshacer = useCallback(() => {
    setSerie(null)
    setPrueba(null)
    setHistorial((h) => (h.pasado.length ? { pasado: h.pasado.slice(0, -1), actual: h.pasado[h.pasado.length - 1], futuro: [h.actual, ...h.futuro] } : h))
  }, [])
  const rehacer = useCallback(() => {
    setSerie(null)
    setPrueba(null)
    setHistorial((h) => (h.futuro.length ? { pasado: [...h.pasado, h.actual], actual: h.futuro[0], futuro: h.futuro.slice(1) } : h))
  }, [])
  const usar = useCallback((h: Herramienta) => {
    setHerramienta(h)
    setSerie(null)
    if (h !== 'elegir') setElegido(null)
  }, [])
  const eliminar = useCallback(
    (id: number) => {
      cambiar((d) => quitar(d, id))
      setElegido(null)
    },
    [cambiar],
  )

  const estado = useRef({ elegido, serie })
  estado.current = { elegido, serie }
  useEffect(() => {
    if (!activo) return
    // En la captura: mientras se dibuja, Ctrl+Z es del dibujo y no de los equipos movidos antes.
    const alTeclear = (e: KeyboardEvent) => {
      const foco = e.target as HTMLElement | null
      if (foco?.closest('input, textarea, select, [contenteditable="true"], [role="dialog"], [role="alertdialog"], [role="menu"]')) return
      const tecla = e.key.toLowerCase()
      const usada = () => {
        e.preventDefault()
        e.stopPropagation()
      }
      if (e.ctrlKey || e.metaKey) {
        if (tecla === 'z' && !e.shiftKey) {
          usada()
          deshacer()
        } else if (tecla === 'y' || tecla === 'z') {
          usada()
          rehacer()
        }
        return
      }
      if (e.altKey) return
      if (tecla === 'escape' || tecla === 'enter') {
        // Enter sobre un botón es presionarlo.
        if (tecla === 'enter' && !estado.current.serie) return
        usada()
        if (estado.current.serie) setSerie(null)
        else usar('elegir')
        setElegido(null)
      } else if ((tecla === 'delete' || tecla === 'backspace') && estado.current.elegido !== null) {
        usada()
        eliminar(estado.current.elegido)
      } else {
        const h = (Object.keys(TECLAS) as Herramienta[]).find((k) => TECLAS[k].toLowerCase() === tecla)
        if (h) {
          usada()
          usar(h)
        }
      }
    }
    window.addEventListener('keydown', alTeclear, true)
    return () => window.removeEventListener('keydown', alTeclear, true)
  }, [activo, deshacer, rehacer, usar, eliminar])

  const conCambios = activo && historial.pasado.length > 0
  // Cerrar la pestaña con un dibujo a medias pide confirmación.
  useEffect(() => {
    if (!conCambios) return
    const avisar = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', avisar)
    return () => window.removeEventListener('beforeunload', avisar)
  }, [conCambios])

  return {
    activo,
    version,
    dibujo: historial.actual,
    herramienta,
    elegido,
    serie,
    conCambios,
    hayPasado: historial.pasado.length > 0,
    hayFuturo: historial.futuro.length > 0,
    empezar,
    terminar,
    cambiar,
    deshacer,
    rehacer,
    usar,
    eliminar,
    setElegido,
    setSerie,
    prueba,
    setPrueba,
  }
}

export type EditorDibujo = ReturnType<typeof useEditorDibujo>
