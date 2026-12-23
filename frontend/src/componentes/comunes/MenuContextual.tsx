import { useEffect, useLayoutEffect, useRef, useState, type ComponentType, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { cn } from '@/lib/utils'

/** Menú del clic derecho sobre un dibujo, fuera de él para no heredar su zoom. Se cierra al presionar afuera, con la rueda o con Esc. */
export function MenuContextual({ x, y, nombre, alCerrar, children }: { x: number; y: number; nombre: string; alCerrar: () => void; children: ReactNode }) {
  const menu = useRef<HTMLDivElement>(null)
  const cerrar = useRef(alCerrar)
  cerrar.current = alCerrar
  const [lugar, setLugar] = useState({ x, y })

  // Cerca del borde de la ventana se corre para verse completo.
  useLayoutEffect(() => {
    const m = menu.current!
    setLugar({ x: Math.min(x, window.innerWidth - m.offsetWidth - 8), y: Math.min(y, window.innerHeight - m.offsetHeight - 8) })
    m.focus({ preventScroll: true })
  }, [x, y])

  useEffect(() => {
    const afuera = (e: Event) => !menu.current?.contains(e.target as globalThis.Node) && cerrar.current()
    const tecla = (e: KeyboardEvent) => e.key === 'Escape' && cerrar.current()
    // En la captura: algunas piezas del dibujo no dejan pasar el clic.
    window.addEventListener('pointerdown', afuera, true)
    window.addEventListener('wheel', afuera, true)
    window.addEventListener('keydown', tecla, true)
    return () => {
      window.removeEventListener('pointerdown', afuera, true)
      window.removeEventListener('wheel', afuera, true)
      window.removeEventListener('keydown', tecla, true)
    }
  }, [])

  return createPortal(
    <div
      ref={menu}
      role="menu"
      aria-label={nombre}
      tabIndex={-1}
      className="fixed z-50 min-w-44 rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-md outline-none"
      style={{ left: lugar.x, top: lugar.y }}
      onPointerDown={(e) => e.stopPropagation()}
      onContextMenu={(e) => {
        e.preventDefault()
        e.stopPropagation()
      }}
    >
      {children}
    </div>,
    document.body,
  )
}

export function OpcionMenu({
  texto,
  icono: Icono,
  peligro,
  onClick,
}: {
  texto: string
  icono: ComponentType<{ className?: string }>
  peligro?: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      role="menuitem"
      className={cn(
        'flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-left',
        peligro ? 'text-destructive hover:bg-destructive/10' : 'hover:bg-accent hover:text-accent-foreground',
      )}
      onClick={onClick}
    >
      <Icono className="size-4" /> {texto}
    </button>
  )
}
