import { createContext, useContext, type ReactNode } from 'react'
import { createPortal } from 'react-dom'

/** Lugares de la página de topologías para el diagrama abierto: panel izquierdo (cables y equipos), barra de arriba (guardar) y pie (ayuda del modo). */
export const RanuraHerramientas = createContext<HTMLElement | null>(null)
export const RanuraBarra = createContext<HTMLElement | null>(null)
export const RanuraAyuda = createContext<HTMLElement | null>(null)

/** En la barra de arriba, a la derecha. */
export function EnBarra({ children }: { children: ReactNode }) {
  const ranura = useContext(RanuraBarra)
  return ranura && createPortal(children, ranura)
}

/** En el pie de la página: qué hace el clic ahora. */
export function EnAyuda({ children }: { children: ReactNode }) {
  const ranura = useContext(RanuraAyuda)
  return ranura && createPortal(children, ranura)
}
