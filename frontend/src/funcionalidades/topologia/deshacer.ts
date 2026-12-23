import { useEffect, useRef } from 'react'
import type { Node, XYPosition } from '@xyflow/react'
import { toast } from 'sonner'
import { atajoBloqueado, useAtajos } from '@/hooks/useAtajos'
import { mensajeError } from '@/funcionalidades/seguridad/errores'

/**
 * Deshacer (Ctrl+Z) y rehacer (Ctrl+Y o Ctrl+Shift+Z) en los diagramas: mover equipos, trasladarlos de ambiente,
 * montarlos en un rack y doblar cables. Cada cambio guarda cómo volver atrás y cómo repetirlo; el historial dura mientras la página
 * esté abierta. Un cambio nuevo borra lo que se podía rehacer.
 */
interface Accion {
  /** Qué se deshace, para el aviso: «mover SW-01». */
  descripcion: string
  deshacer: () => Promise<unknown> | void
  rehacer: () => Promise<unknown> | void
  /** Cambios solo en pantalla de un diagrama: se descartan al cerrarlo. */
  ambito?: symbol
}

const MAXIMO = 50
let pasado: Accion[] = []
let futuro: Accion[] = []
let ocupado = false

/** Un cambio que ya no se puede deshacer o rehacer; el mensaje dice por qué. */
export class NoReversible extends Error {}

/** Devuelve cómo deshacerlo desde su aviso: solo si sigue siendo el último cambio. */
export function registrarDeshacer(accion: Accion) {
  pasado = [...pasado.slice(-(MAXIMO - 1)), accion]
  futuro = []
  return () => {
    if (pasado[pasado.length - 1] === accion) void ejecutar(true)
    else toast.info('Hubo cambios después: deshágalos en orden con Ctrl+Z.', { id: 'historial' })
  }
}

function descartar(ambito: symbol) {
  pasado = pasado.filter((a) => a.ambito !== ambito)
  futuro = futuro.filter((a) => a.ambito !== ambito)
}

async function ejecutar(atras: boolean) {
  const origen = atras ? pasado : futuro
  const accion = origen[origen.length - 1]
  if (!accion) {
    toast.info(atras ? 'No hay nada que deshacer.' : 'No hay nada que rehacer.', { id: 'historial' })
    return
  }
  if (ocupado) return
  ocupado = true
  if (atras) pasado = pasado.slice(0, -1)
  else futuro = futuro.slice(0, -1)
  try {
    await (atras ? accion.deshacer() : accion.rehacer())
    if (atras) futuro = [...futuro, accion]
    else pasado = [...pasado, accion]
    toast.success(`${atras ? 'Deshecho' : 'Rehecho'}: ${accion.descripcion}.`, { id: 'historial' })
  } catch (e) {
    toast.error(`No se pudo ${atras ? 'deshacer' : 'rehacer'} ${accion.descripcion}: ${e instanceof NoReversible ? e.message : mensajeError(e)}`, { id: 'historial' })
  } finally {
    ocupado = false
  }
}

let montados = 0
function alTeclear(e: KeyboardEvent) {
  if (!(e.ctrlKey || e.metaKey) || e.altKey) return
  const tecla = e.key.toLowerCase()
  const atras = tecla === 'z' && !e.shiftKey
  const adelante = (tecla === 'y' && !e.shiftKey) || (tecla === 'z' && e.shiftKey)
  if (!atras && !adelante) return
  // En un campo de texto, el atajo es el del campo; con un diálogo abierto, no se toca el diagrama.
  if (atajoBloqueado(e)) return
  e.preventDefault()
  void ejecutar(atras)
}

/** Activa Ctrl+Z / Ctrl+Y mientras haya un diagrama en pantalla (un solo oyente aunque haya varios). */
export function useAtajoDeshacer() {
  useAtajos('Cambios', [
    { teclas: 'Ctrl+Z', texto: 'Deshacer' },
    { teclas: 'Ctrl+Y', texto: 'Rehacer' },
  ])
  useEffect(() => {
    if (montados++ === 0) window.addEventListener('keydown', alTeclear)
    return () => {
      if (--montados === 0) window.removeEventListener('keydown', alTeclear)
    }
  }, [])
}

type Lugar = { position: XYPosition; parentId?: string }

/**
 * Deshacer y rehacer el arrastre de equipos que solo cambia la pantalla (luego se guarda con un botón o en el
 * navegador). Devuelve los manejadores de inicio y fin del arrastre; `alAplicar` se llama tras deshacer o rehacer
 * (para marcar cambios sin guardar o persistir). Activa también el atajo de teclado.
 */
export function useDeshacerArrastre<N extends Node>(
  setNodos: (f: (ns: N[]) => N[]) => void,
  alAplicar?: () => void,
  nombre: (n: N) => string = (n) => String((n.data as { nombre?: unknown }).nombre ?? 'equipo'),
) {
  useAtajoDeshacer()
  const ambito = useRef(Symbol('diagrama')).current
  const inicio = useRef(new Map<string, Lugar>())
  const aplicar = useRef(alAplicar)
  aplicar.current = alAplicar
  useEffect(() => () => descartar(ambito), [ambito])

  const poner = (lugares: Map<string, Lugar>) => {
    setNodos((ns) => ns.map((n) => (lugares.has(n.id) ? ({ ...n, ...lugares.get(n.id)! } as N) : n)))
    // Tras redibujar, para que se guarde lo que se ve.
    setTimeout(() => aplicar.current?.(), 0)
  }

  return {
    onNodeDragStart: (_: unknown, _n: N, nodos: N[]) => {
      inicio.current = new Map(nodos.map((n) => [n.id, { position: n.position, parentId: n.parentId }]))
    },
    onNodeDragStop: (_: unknown, n: N, nodos: N[]) => {
      const antes = inicio.current
      const despues = new Map(nodos.map((x) => [x.id, { position: x.position, parentId: x.parentId }]))
      const movido = [...despues].some(([id, l]) => {
        const a = antes.get(id)
        return !a || a.position.x !== l.position.x || a.position.y !== l.position.y
      })
      if (!movido || antes.size === 0) return
      registrarDeshacer({
        descripcion: nodos.length > 1 ? `mover ${nodos.length} equipos` : `mover ${nombre(n)}`,
        deshacer: () => poner(antes),
        rehacer: () => poner(despues),
        ambito,
      })
    },
  }
}
