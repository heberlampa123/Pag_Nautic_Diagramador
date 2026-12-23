import { ArrowLeft, DoorOpen } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { cn } from '@/lib/utils'

/**
 * Piezas de los paneles laterales de los diagramas, con estilo de equipo de red: placa de identificación,
 * lecturas como un display, LEDs de estado y un directorio de pisos o ambientes.
 */

/** Barra de botones arriba, dibujo y panel a la derecha, de borde a borde como las topologías: piso y edificio de Sedes y ambientes, y plano. */
export function MarcoPanel({
  children,
  barra,
  panel,
  izquierda,
  fondo,
}: {
  children: React.ReactNode
  barra: React.ReactNode
  panel: React.ReactNode
  /** Lo que se agrega al dibujo, en el mismo lugar que los cables y equipos de las topologías. */
  izquierda?: React.ReactNode
  fondo?: string
}) {
  return (
    <div
      className={cn(
        '-m-4 grid h-[calc(100vh-4rem)] min-h-96 overflow-hidden lg:-m-6 lg:grid-rows-[auto_1fr]',
        izquierda ? 'grid-rows-[auto_auto_1fr_auto] lg:grid-cols-[220px_1fr_340px]' : 'grid-rows-[auto_1fr_auto] lg:grid-cols-[1fr_340px]',
      )}
    >
      <header className="col-span-full flex flex-wrap items-center gap-2 border-b bg-card px-3 py-2 text-sm">{barra}</header>
      {izquierda && <aside className="max-h-52 overflow-auto border-b bg-card p-3 lg:max-h-none lg:border-r lg:border-b-0">{izquierda}</aside>}
      <div key="dibujo" className="relative min-h-72 overflow-hidden" style={{ background: fondo }}>
        {children}
      </div>
      <aside className="max-h-80 overflow-auto border-t bg-card p-3 lg:max-h-none lg:border-t-0 lg:border-l">{panel}</aside>
    </div>
  )
}

/** Regreso al lugar que contiene al que se muestra: siempre arriba del panel. */
export function VolverPanel({ texto, onClick }: { texto: string; onClick: () => void }) {
  return (
    <Button variant="outline" size="sm" className="self-start justify-self-start" onClick={onClick}>
      <ArrowLeft /> {texto}
    </Button>
  )
}

/** Acciones sobre el lugar, en partes iguales y siempre a la vista al pie del panel (en columna, con `min-h-full` y `p-3`). */
export function PiePanel({ children }: { children: React.ReactNode }) {
  return <div className="sticky -bottom-3 -mx-3 -mb-3 mt-auto flex gap-2 border-t bg-card p-3 *:flex-1">{children}</div>
}

/** Título de sección en letra técnica, con un contador opcional a la derecha. */
export function Seccion({ titulo, cuenta, children, className }: { titulo: string; cuenta?: number; children: React.ReactNode; className?: string }) {
  return (
    <section className={cn('grid grid-cols-[minmax(0,1fr)] gap-1.5', className)}>
      <div className="flex items-baseline justify-between font-mono text-[10px] tracking-[.18em] text-muted-foreground uppercase">
        <span>{titulo}</span>
        {cuenta !== undefined && <span className="tabular-nums">{String(cuenta).padStart(2, '0')}</span>}
      </div>
      {children}
    </section>
  )
}

/** Placa de identificación: la sigla en un bloque oscuro (como la etiqueta de un equipo) y el nombre al lado. */
export function Placa({ sigla, tipo, nombre, detalle, extra }: { sigla: string; tipo: string; nombre: React.ReactNode; detalle?: React.ReactNode; extra?: React.ReactNode }) {
  return (
    <div className="flex items-stretch gap-3">
      <span className="flex min-w-12 items-center justify-center rounded-md bg-foreground px-2 font-mono text-lg font-semibold tracking-tight text-background">
        {sigla}
      </span>
      <div className="min-w-0 flex-1 py-0.5">
        <p className="font-mono text-[10px] tracking-[.18em] text-muted-foreground uppercase">{tipo}</p>
        <p className="truncate text-[15px] leading-tight font-semibold">{nombre}</p>
        {detalle && <p className="truncate text-xs text-muted-foreground">{detalle}</p>}
        {extra}
      </div>
    </div>
  )
}

/** LED de estado: verde (bien), rojo (alerta) o apagado (vacío). */
function Led({ estado }: { estado: 'bien' | 'alerta' | 'apagado' }) {
  return (
    <span
      aria-hidden
      className={cn(
        'inline-block size-1.5 shrink-0 rounded-full',
        estado === 'bien' && 'bg-emerald-500 shadow-[0_0_6px_1px] shadow-emerald-500/60',
        estado === 'alerta' && 'animate-pulse bg-red-500 shadow-[0_0_6px_1px] shadow-red-500/60',
        estado === 'apagado' && 'bg-muted-foreground/30',
      )}
    />
  )
}

/** Lecturas en una sola franja, como el display de un equipo: número grande y su nombre debajo. */
export function Lecturas({ items }: { items: { etiqueta: string; valor: number; alerta?: boolean }[] }) {
  return (
    <div className="grid grid-cols-2 overflow-hidden rounded-md border bg-muted/20">
      {items.map((l, i) => (
        <div key={l.etiqueta} className={cn('px-3 py-2', i % 2 === 1 && 'border-l', i >= 2 && 'border-t')}>
          <p className={cn('font-mono text-2xl leading-none font-semibold tabular-nums', l.alerta && 'text-red-600 dark:text-red-400')}>
            {String(l.valor).padStart(2, '0')}
          </p>
          <p className="mt-1 flex items-center gap-1.5 text-[11px] text-muted-foreground">
            {l.alerta !== undefined && <Led estado={l.alerta ? 'alerta' : 'bien'} />}
            {l.etiqueta}
          </p>
        </div>
      ))}
    </div>
  )
}

/**
 * Entrada del directorio (piso o ambiente): índice, nombre, LED y cantidad de equipos; presionarla muestra sus datos.
 * Si se puede entrar al lugar, «Abrir» va al lado: igual en Sedes y ambientes y en las topologías.
 */
export function Entrada({
  indice,
  nombre,
  detalle,
  equipos,
  alerta = false,
  onClick,
  alAbrir,
}: {
  indice: string
  nombre: string
  detalle?: string
  equipos: number | null
  alerta?: boolean
  onClick: () => void
  alAbrir?: () => void
}) {
  const fila = (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'group relative flex items-center gap-3 py-2 pr-1 pl-2 text-left text-sm transition-colors hover:bg-muted/40',
        alAbrir ? 'w-0 flex-1' : 'w-full border-b border-dashed last:border-0',
      )}
    >
      <span className="absolute inset-y-1 left-0 w-0.5 rounded-full bg-primary opacity-0 transition-opacity group-hover:opacity-100" />
      <span className="w-5 font-mono text-[11px] text-muted-foreground tabular-nums">{indice}</span>
      <span className="min-w-0 flex-1">
        <span className="block truncate font-medium">{nombre}</span>
        {detalle && <span className="block truncate text-[11px] text-muted-foreground">{detalle}</span>}
      </span>
      <Led estado={alerta ? 'alerta' : equipos ? 'bien' : 'apagado'} />
      <span className="w-6 text-right font-mono text-xs tabular-nums">{equipos ?? '—'}</span>
    </button>
  )
  if (!alAbrir) return fila
  return (
    <div className="flex items-center gap-2 border-b border-dashed last:border-0">
      {fila}
      <Button size="sm" aria-label={`Abrir ${nombre}`} onClick={alAbrir}>
        <DoorOpen /> Abrir
      </Button>
    </div>
  )
}

/** Indicación breve de qué hacer, como una línea de consola. */
export function Pista({ children }: { children: React.ReactNode }) {
  return (
    <p className="flex gap-1.5 text-xs leading-relaxed text-muted-foreground">
      <span className="font-mono text-primary">›</span>
      <span>{children}</span>
    </p>
  )
}
