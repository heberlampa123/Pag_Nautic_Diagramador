import { useEffect, useMemo, useState } from 'react'
import { Eraser, Hand, MousePointer2, Radio, type LucideIcon } from 'lucide-react'
import { useAtajos } from '@/hooks/useAtajos'
import { cn } from '@/lib/utils'
import { EnAyuda } from '../ranuras'
import { BarraFlotante, BotonBarra } from './BarraFlotante'

/**
 * Modos del puntero en los diagramas, como en los programas de dibujo:
 * seleccionar (clic para ver detalles, sin mover nada por accidente), mano (también ve detalles con un clic, y
 * arrastra equipos), borrar conexión (clic en un cable para quitarlo) y probar conexión (clic en dos equipos).
 */
type Modo = 'seleccionar' | 'mano' | 'borrar' | 'probar'

const MODOS: { modo: Modo; icono: LucideIcon; nombre: string; tecla: string }[] = [
  { modo: 'seleccionar', icono: MousePointer2, nombre: 'Puntero: ver detalles sin mover nada', tecla: 'V' },
  { modo: 'mano', icono: Hand, nombre: 'Mano: mover equipos y ver detalles', tecla: 'H' },
  { modo: 'borrar', icono: Eraser, nombre: 'Borrar conexión: clic en un cable', tecla: 'E' },
  { modo: 'probar', icono: Radio, nombre: 'Probar conexión: ver si dos equipos se comunican', tecla: 'P' },
]

/** Con el puntero y con la mano, un clic muestra los detalles; borrar y probar usan el clic para lo suyo. */
export const verDetalles = (modo: Modo) => modo === 'seleccionar' || modo === 'mano'

/**
 * Lienzo donde la mano arrastra y también elige: un temblor de pocos píxeles sigue siendo un clic, arrastrar no elige, y
 * no hay selección múltiple, porque al soltar solo se guarda el equipo arrastrado.
 */
export const LIENZO_MODOS = {
  nodeDragThreshold: 4,
  selectNodesOnDrag: false,
  selectionKeyCode: null,
  multiSelectionKeyCode: null,
  // Las flechas moverían el equipo elegido solo en pantalla, sin guardarlo.
  disableKeyboardA11y: true,
}

/** Modo actual con sus atajos: V, H, E, P; Esc vuelve a seleccionar. */
export function useModoHerramienta(puedeBorrar: boolean) {
  const [modo, setModo] = useState<Modo>('seleccionar')
  useEffect(() => {
    const alTeclear = (e: KeyboardEvent) => {
      if (e.ctrlKey || e.metaKey || e.altKey) return
      const destino = e.target as HTMLElement | null
      if (destino?.closest('input, textarea, select, [contenteditable="true"], [role="dialog"], [role="alertdialog"], [role="menu"]')) return
      const tecla = e.key.toLowerCase()
      if (tecla === 'escape') return setModo('seleccionar')
      const elegido = MODOS.find((m) => m.tecla.toLowerCase() === tecla)
      if (!elegido || (elegido.modo === 'borrar' && !puedeBorrar)) return
      setModo(elegido.modo)
    }
    window.addEventListener('keydown', alTeclear)
    return () => window.removeEventListener('keydown', alTeclear)
  }, [puedeBorrar])
  return [modo, setModo] as const
}

/** Solo con la mano se arrastran equipos: en los demás modos ningún nodo se mueve, aunque el suyo lo permita. */
export function useNodosDelModo<T extends { draggable?: boolean }>(nodos: T[], modo: Modo): T[] {
  return useMemo(() => (modo === 'mano' ? nodos : nodos.map((n) => (n.draggable ? { ...n, draggable: false } : n))), [nodos, modo])
}

/**
 * Clases del lienzo según el modo (estilos en index.css): al pasar por un cable los demás se atenúan para seguirlo;
 * cursor de mano; y cables que se marcan en rojo en modo borrar.
 */
export function clasesModo(modo: Modo) {
  return cn('seguir-cables', modo === 'mano' && 'modo-mano', modo === 'borrar' && 'modo-borrar', modo === 'probar' && 'modo-probar')
}

/** Barra flotante de modos: solo íconos, con su nombre y atajo al pasar el ratón. */
export function BarraModos({ modo, alCambiar, puedeBorrar }: { modo: Modo; alCambiar: (m: Modo) => void; puedeBorrar: boolean }) {
  const modos = MODOS.filter((m) => m.modo !== 'borrar' || puedeBorrar)
  useAtajos('Herramientas', [...modos.map((m) => ({ teclas: m.tecla, texto: m.nombre })), { teclas: 'Esc', texto: 'Soltar el cable o volver al puntero' }])
  return (
    <BarraFlotante nombre="Herramientas del diagrama">
      {modos.map(({ modo: m, icono, nombre, tecla }) => (
        <BotonBarra key={m} icono={icono} nombre={nombre} tecla={tecla} activo={modo === m} peligro={m === 'borrar'} onClick={() => alCambiar(m)} />
      ))}
    </BarraFlotante>
  )
}

/** Ayuda del pie: qué se puede hacer ahora, según el modo y el cable en la mano. */
export function AyudaModo({ modo, cable, puntero, puedeMover }: { modo: Modo; cable: boolean; /** Lo propio de este diagrama con el puntero. */ puntero?: string; puedeMover: boolean }) {
  const ver = 'Clic: ver detalles'
  const textos: Record<Modo, string> = {
    seleccionar: puntero ? `${ver} · ${puntero}` : ver,
    mano: puedeMover ? `Arrastre un equipo para moverlo · ${ver} · Ctrl+Z deshace` : ver,
    borrar: 'Clic en un cable para quitarlo · Esc: volver al puntero',
    probar: 'Clic en dos equipos para ver si se comunican · Esc: volver al puntero',
  }
  return <EnAyuda>{cable ? 'Clic en un equipo y elija su puerto; luego, el otro extremo · Esc: soltar el cable' : textos[modo]}</EnAyuda>
}
