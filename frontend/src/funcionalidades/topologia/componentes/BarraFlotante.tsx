import type { ComponentType, ReactNode } from 'react'
import { cn } from '@/lib/utils'

/** Barra vertical de íconos sobre el dibujo: cada botón dice su nombre al pasar el ratón. */
export function BarraFlotante({ nombre, children }: { nombre: string; children: ReactNode }) {
  return (
    <div role="toolbar" aria-label={nombre} className="flex flex-col gap-0.5 rounded-lg border bg-background/95 p-1 shadow-md backdrop-blur">
      {children}
    </div>
  )
}

const claseBoton = (activo: boolean, peligro = false) =>
  cn(
    'relative flex size-8 items-center justify-center rounded-md transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50',
    activo ? (peligro ? 'bg-red-500 text-white' : 'bg-foreground text-background') : 'text-muted-foreground hover:bg-muted hover:text-foreground',
  )

export function BotonBarra({
  icono: Icono,
  nombre,
  tecla,
  activo,
  peligro,
  onClick,
}: {
  icono: ComponentType<{ className?: string }>
  nombre: string
  tecla?: string
  /** Sin él, el botón hace algo una vez; con él, se queda encendido o apagado. */
  activo?: boolean
  peligro?: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      title={tecla ? `${nombre} (${tecla})` : nombre}
      aria-label={nombre}
      aria-pressed={activo}
      onClick={onClick}
      className={claseBoton(!!activo, peligro)}
    >
      <Icono className="size-4" />
      {tecla && <span className={cn('absolute right-0.5 bottom-0 font-mono text-[8px] leading-none', activo ? 'opacity-70' : 'opacity-40')}>{tecla}</span>}
    </button>
  )
}
