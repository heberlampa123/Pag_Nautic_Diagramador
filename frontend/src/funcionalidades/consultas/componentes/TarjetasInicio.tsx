import type { ReactNode } from 'react'
import { CheckCircle2, ChevronRight, MapPinOff, Tag } from 'lucide-react'
import { Link } from 'react-router-dom'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { EtiquetaEstado } from '@/funcionalidades/dispositivos/componentes/EtiquetaEstado'
import { ESTADOS } from '@/funcionalidades/dispositivos/tipos'
import { cn } from '@/lib/utils'
import type { Movimiento, ResumenInicio } from '../inicio'

function Tarjeta({ titulo, className, children }: { titulo: string; className?: string; children: ReactNode }) {
  return (
    <section className={cn('min-w-0 rounded-xl border bg-card p-4 shadow-xs', className)}>
      <h3 className="mb-3 text-sm font-semibold">{titulo}</h3>
      {children}
    </section>
  )
}

function IconoTipo({ icono, className = '' }: { icono: string; className?: string }) {
  const Icono = iconoDeTipo(icono)
  const tono = tonoDeTipo(icono)
  return (
    <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-lg border', tono.fondo, className)}>
      <Icono className={cn('size-4', tono.icono)} aria-hidden />
    </span>
  )
}

const FILA = 'group -mx-2 flex items-center gap-3 rounded-lg px-2 py-1.5 outline-none transition-colors hover:bg-primary/5 focus-visible:ring-3 focus-visible:ring-ring/50'

const formato = new Intl.RelativeTimeFormat('es', { numeric: 'auto' })

function hace(iso: string, ahora: Date) {
  const minutos = Math.round((new Date(iso).getTime() - ahora.getTime()) / 60_000)
  if (minutos > -60) return formato.format(Math.min(0, minutos), 'minute')
  if (minutos > -60 * 24) return formato.format(Math.round(minutos / 60), 'hour')
  return formato.format(Math.round(minutos / 1440), 'day')
}

function describir(m: Movimiento): string {
  switch (m.tipo_evento) {
    case 'alta':
      return 'se registró en el inventario'
    case 'cambio_ubicacion':
      return m.destino ? `pasó a ${m.destino}` : 'volvió al almacén'
    case 'cambio_estado':
      return m.estado_nuevo ? `ahora está «${ESTADOS[m.estado_nuevo]}»` : 'cambió de estado'
    case 'conexion':
      return `se conectó con ${m.otro ?? 'otro equipo'}`
    case 'desconexion':
      return `se desconectó de ${m.otro ?? 'otro equipo'}`
    case 'cambio_custodio':
      return 'cambió de custodio'
    case 'mantenimiento':
      return 'tuvo un mantenimiento'
    case 'reemplazo':
      return 'fue reemplazado'
    default:
      return 'se corrigió su modelo'
  }
}

/** Lo último que pasó, unido por un cable del más reciente al más antiguo. */
export function UltimosMovimientos({ movimientos, ahora }: { movimientos: Movimiento[]; ahora: Date }) {
  return (
    <Tarjeta titulo="Últimos movimientos">
      {movimientos.length === 0 && <p className="text-sm text-muted-foreground">Todavía no hay movimientos.</p>}
      <ol className="relative">
        {movimientos.length > 1 && <span className="absolute top-5 bottom-5 left-[15px] w-0.5 rounded bg-blue-500/30" aria-hidden />}
        {movimientos.map((m) => (
          <li key={m.id}>
            <EnlaceFicha id={m.dispositivo.id} className={FILA}>
              <IconoTipo icono={m.dispositivo.icono} className="relative" />
              <span className="min-w-0 flex-1 text-sm leading-snug">
                <span className="font-medium transition-colors group-hover:text-primary">{m.dispositivo.nombre}</span> {describir(m)}
                <span className="block text-xs text-muted-foreground">
                  {hace(m.ocurrido_en, ahora)} · {m.autor ?? 'Sistema'}
                </span>
              </span>
            </EnlaceFicha>
          </li>
        ))}
      </ol>
    </Tarjeta>
  )
}

export function NecesitaAtencion({ resumen }: { resumen: ResumenInicio }) {
  const { por_ubicar, sin_codigo } = resumen.equipos
  const pendientes = [
    { total: por_ubicar, texto: 'por ubicar en un ambiente', icono: MapPinOff, a: '/dispositivos?por_ubicar=1' },
    { total: sin_codigo, texto: 'sin código patrimonial', icono: Tag, a: '/dispositivos?pendientes=1' },
  ].filter((p) => p.total > 0)

  return (
    <Tarjeta titulo="Necesita atención">
      {resumen.atencion.length === 0 && pendientes.length === 0 && (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
          <CheckCircle2 className="size-4 text-emerald-500" aria-hidden /> Todo en orden.
        </p>
      )}
      {resumen.atencion.map((d) => (
        <EnlaceFicha key={d.id} id={d.id} className={FILA}>
          <IconoTipo icono={d.icono} />
          <span className="min-w-0 flex-1">
            <span className="block truncate text-sm font-medium transition-colors group-hover:text-primary">{d.nombre}</span>
            <span className="block truncate text-xs text-muted-foreground">{d.lugar ?? 'Por ubicar'}</span>
          </span>
          <EtiquetaEstado estado={d.estado} />
        </EnlaceFicha>
      ))}
      {pendientes.map(({ total, texto, icono: Icono, a }) => (
        <Link key={a} to={a} className={FILA}>
          <span className="flex size-8 shrink-0 items-center justify-center rounded-lg border bg-muted/60">
            <Icono className="size-4 text-muted-foreground" aria-hidden />
          </span>
          <span className="min-w-0 flex-1 text-sm">
            <b className="font-semibold tabular-nums">{total}</b> {texto}
          </span>
          <ChevronRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-primary" aria-hidden />
        </Link>
      ))}
    </Tarjeta>
  )
}

export function TiposDeEquipo({ tipos }: { tipos: ResumenInicio['tipos'] }) {
  const mayor = Math.max(1, ...tipos.map((t) => t.total))
  return (
    <Tarjeta titulo="Qué hay en la red" className="lg:col-span-2 xl:col-span-1">
      {tipos.length === 0 && <p className="text-sm text-muted-foreground">Todavía no hay equipos.</p>}
      {tipos.map((t) => (
        <Link key={t.id} to={`/dispositivos?tipo_id=${t.id}`} className={FILA}>
          <IconoTipo icono={t.icono} />
          <span className="min-w-0 flex-1">
            <span className="flex justify-between gap-2 text-sm">
              <span className="truncate transition-colors group-hover:text-primary">{t.nombre}</span>
              <span className="font-medium tabular-nums">{t.total}</span>
            </span>
            <span className="mt-1 block h-1.5 rounded-full bg-muted">
              <span className="block h-full rounded-full bg-primary/70 transition-colors group-hover:bg-primary" style={{ width: `${(t.total / mayor) * 100}%` }} />
            </span>
          </span>
        </Link>
      ))}
    </Tarjeta>
  )
}
