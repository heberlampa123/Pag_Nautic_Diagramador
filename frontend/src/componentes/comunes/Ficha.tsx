import type { ReactElement, ReactNode } from 'react'
import { ChevronRight, X, type LucideIcon } from 'lucide-react'
import { Button } from '@/componentes/ui/button'

/* Piezas de las ventanas de detalles (equipos, unidades y custodios) y de los paneles de los diagramas, para que todas se lean igual. */

export interface TonoFicha {
  icono: string
  fondo: string
}

/** Pestaña de la ficha. `cuenta`: dato corto junto al nombre, como «2/24». */
export interface PestanaFicha<P extends string> {
  id: P
  texto: string
  icono?: LucideIcon
  cuenta?: string
}

export interface PropsCabecera<P extends string> {
  icono: LucideIcon
  tono: TonoFicha
  titulo: string
  subtitulo?: string
  pestanas: PestanaFicha<P>[]
  pestana: P
  alElegir: (p: P) => void
  alCerrar: () => void
  textoCerrar: string
  className?: string
  estado?: ReactNode
  /** Botón a la izquierda de «cerrar». */
  accion?: ReactNode
}

export function CabeceraFicha<P extends string>({
  icono: Icono,
  tono,
  titulo,
  subtitulo,
  pestanas,
  pestana,
  alElegir,
  alCerrar,
  textoCerrar,
  className = '',
  estado,
  accion,
}: PropsCabecera<P>) {
  return (
    <header className={`border-b px-4 pt-4 ${className}`}>
      <div className="flex items-center gap-3">
        <span className={`flex size-11 shrink-0 items-center justify-center rounded-xl border ${tono.fondo}`}>
          <Icono className={`size-6 ${tono.icono}`} aria-hidden />
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            <h2 className="line-clamp-2 text-base leading-tight font-semibold break-words" title={titulo}>
              {titulo}
            </h2>
            {estado}
          </div>
          {subtitulo && <p className="truncate mt-0.5 text-xs text-muted-foreground">{subtitulo}</p>}
        </div>
        {accion}
        <Button variant="ghost" size="icon-sm" aria-label={textoCerrar} title={textoCerrar} onClick={alCerrar}>
          <X />
        </Button>
      </div>
      <div role="tablist" className="mt-3 flex gap-2">
        {pestanas.map(({ id: p, texto, icono: IconoPestana, cuenta }) => (
          <button
            key={p}
            type="button"
            role="tab"
            aria-selected={p === pestana}
            onClick={() => alElegir(p)}
            className={`flex items-center gap-1.5 border-b-2 px-2 py-2 text-[13px] whitespace-nowrap transition-colors ${
              p === pestana ? 'border-primary font-medium' : 'border-transparent text-muted-foreground hover:text-foreground'
            }`}
          >
            {IconoPestana && <IconoPestana className="size-4" aria-hidden />}
            {texto}
            {cuenta && <span className="rounded-full bg-muted px-1.5 text-[11px] font-normal text-muted-foreground tabular-nums">{cuenta}</span>}
          </button>
        ))}
      </div>
    </header>
  )
}

interface PropsTarjeta {
  icono: LucideIcon
  etiqueta: string
  valor: string
  detalle?: string
  /** Lo que hace al presionarla; sin ella solo se lee. */
  accion?: { texto: string; nombre: string; alPresionar: () => void }
  /** En los paneles angostos la acción va arriba, para ocupar menos alto. */
  compacta?: boolean
  children?: ReactNode
}

/** Dato que se cambia presionando cualquier parte de su tarjeta. */
export function TarjetaCambio({ icono: Icono, etiqueta, valor, detalle, accion, compacta = false, children }: PropsTarjeta) {
  const pie = accion && (
    <span className="flex items-center text-xs text-muted-foreground transition-colors group-hover:text-primary" aria-hidden>
      {accion.texto}
      <ChevronRight className="size-3.5 transition-transform group-hover:translate-x-0.5" />
    </span>
  )
  return (
    <div className={`group relative flex flex-col rounded-xl border bg-card p-3 shadow-xs transition-colors ${accion ? 'hover:border-primary/60 hover:bg-primary/5' : ''}`}>
      {accion && (
        <button
          type="button"
          aria-label={accion.nombre}
          onClick={accion.alPresionar}
          className="absolute inset-0 cursor-pointer rounded-xl outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
        />
      )}
      <div className="flex min-h-6 items-center gap-1.5 text-xs text-muted-foreground">
        <Icono className="size-4 shrink-0" aria-hidden />
        <span className="flex-1">{etiqueta}</span>
        {children && <span className="relative z-10 -my-1 flex">{children}</span>}
        {compacta && pie}
      </div>
      <p className="mt-1 text-sm leading-snug font-medium break-words">{valor}</p>
      {detalle && <p className="text-xs leading-snug break-words text-muted-foreground">{detalle}</p>}
      {!compacta && pie && <div className="mt-auto pt-2">{pie}</div>}
    </div>
  )
}

/** Botón de ícono que lleva a otro lugar, dentro de una `TarjetaCambio`. */
export function IconoEnlace({ texto, icono: Icono, enlace }: { texto: string; icono: LucideIcon; enlace: ReactElement }) {
  return (
    <Button variant="ghost" size="icon-xs" aria-label={texto} title={texto} nativeButton={false} render={enlace}>
      <Icono />
    </Button>
  )
}

export type Dato = [etiqueta: string, valor: ReactNode]

/** Datos con su nombre a la izquierda. `ancho`: toda la fila, en dos columnas si hay lugar. */
export function GrupoDatos({ titulo, datos, ancho = false }: { titulo: string; datos: Dato[]; ancho?: boolean }) {
  if (datos.length === 0) return null
  return (
    <section className={`@container rounded-xl border bg-card p-3 shadow-xs ${ancho ? 'col-span-full' : ''}`}>
      <h3 className="mb-1.5 text-sm font-semibold">{titulo}</h3>
      <dl className={ancho ? 'grid gap-x-8 @lg:grid-cols-2' : undefined}>
        {datos.map(([etiqueta, valor]) => (
          <div key={etiqueta} className="flex items-baseline justify-between gap-4 py-1 text-sm">
            <dt className="shrink-0 text-muted-foreground">{etiqueta}</dt>
            <dd className="min-w-0 text-right break-words">{valor || '—'}</dd>
          </div>
        ))}
      </dl>
    </section>
  )
}
