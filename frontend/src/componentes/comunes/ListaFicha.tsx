import type { ReactNode } from 'react'
import { ChevronRight, type LucideIcon } from 'lucide-react'
import type { TonoFicha } from '@/componentes/comunes/Ficha'

interface PropsLista {
  cargando?: boolean
  error?: boolean
  /** Texto cuando no hay ninguno. */
  vacio: string
  mostrados: number
  /** Si hay más de los que se muestran, se avisa. */
  total?: number
  children: ReactNode
}

/** Lista dentro de unos detalles; cada fila lleva a lo que nombra. */
export function ListaFicha({ cargando, error, vacio, mostrados, total = mostrados, children }: PropsLista) {
  if (cargando || error || mostrados === 0) {
    return (
      <p className={`rounded-xl border border-dashed p-4 text-center text-sm ${error ? 'text-destructive' : 'text-muted-foreground'}`}>
        {cargando ? 'Cargando…' : error ? 'No se pudo cargar la lista.' : vacio}
      </p>
    )
  }
  return (
    <>
      <ul className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">{children}</ul>
      {total > mostrados && (
        <p className="mt-2 text-xs text-muted-foreground">
          Se muestran {mostrados} de {total}.
        </p>
      )}
    </>
  )
}

interface PropsFila {
  icono: LucideIcon
  tono: TonoFicha
  nombre: string
  detalle?: string | null
  /** A la derecha, antes de la flecha. */
  estado?: ReactNode
  /** Recibe las clases y el contenido de la fila, que se presiona entera; sin él solo se lee. */
  enlace?: (className: string, contenido: ReactNode) => ReactNode
  /** Botón al final, aparte de lo que se presiona. */
  accion?: ReactNode
}

export function FilaFicha({ icono: Icono, tono, nombre, detalle, estado, enlace, accion }: PropsFila) {
  const base = 'flex min-w-0 flex-1 items-center gap-3 px-3 py-2'
  const contenido = (
    <>
      <span className={`flex size-8 shrink-0 items-center justify-center rounded-lg border ${tono.fondo}`}>
        <Icono className={`size-4 ${tono.icono}`} aria-hidden />
      </span>
      <span className="min-w-0 flex-1">
        <span className="block text-sm font-medium break-words transition-colors group-hover:text-primary">{nombre}</span>
        {detalle && <span className="block text-xs break-words text-muted-foreground">{detalle}</span>}
      </span>
      {estado}
      {enlace && (
        <ChevronRight
          className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
          aria-hidden
        />
      )}
    </>
  )
  return (
    <li className="flex items-center">
      {enlace ? (
        enlace(
          `group ${base} outline-none transition-colors hover:bg-primary/5 focus-visible:bg-primary/5 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset`,
          contenido,
        )
      ) : (
        <div className={base}>{contenido}</div>
      )}
      {accion && <span className="pr-2">{accion}</span>}
    </li>
  )
}
