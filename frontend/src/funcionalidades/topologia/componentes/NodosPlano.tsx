import { contar } from '@/lib/textos'
import { memo } from 'react'
import { Handle, Position, type Node, type NodeProps, type XYPosition } from '@xyflow/react'
import { posicionInicial } from '@/funcionalidades/planos/grilla'
import type { DispositivoPlano, Plano } from '@/funcionalidades/planos/tipos'

export type NodoAmbiente = Node<{ nombre: string; detalle: string; destino: boolean; conFondo?: boolean }, 'ambiente'>
export type NodoRack = Node<{ nombre: string; icono: string; montados: number }, 'rack'>

export { CELDA } from '@/funcionalidades/planos/grilla'

/** Ambiente con la posición y el tamaño del plano del piso (igual que en Infraestructura). */
export const Ambiente = memo(function Ambiente({ data, selected }: NodeProps<NodoAmbiente>) {
  return (
    <div
      // Con plano (imagen o dibujo), el ambiente es transparente: los muros del plano lo delimitan.
      className={`size-full rounded-md border-2 p-2 transition-colors ${data.conFondo ? '' : 'bg-background/60'} ${
        data.destino ? 'border-primary bg-primary/10' : selected ? 'border-primary' : data.conFondo ? 'border-transparent' : 'border-foreground/30'
      }`}
    >
      {/* Solo el nombre: el tipo de ambiente se ve en el panel de la derecha. */}
      <p className="truncate text-[10px] leading-tight font-medium" title={data.detalle}>
        {data.nombre}
      </p>
    </div>
  )
})

/**
 * Rack o gabinete en un solo ícono, con la cantidad de equipos montados: los cables de esos equipos llegan al rack.
 * Su interior (equipos y conexiones) se ve en la vista del rack.
 */
export const Rack = memo(function Rack({ data, selected }: NodeProps<NodoRack>) {
  // Ranuras del frente: encendidas tantas como equipos montados (hasta 5).
  const ranuras = Array.from({ length: 5 }, (_, i) => i < data.montados)
  return (
    <div className="flex w-16 flex-col items-center gap-0.5" title={`${data.nombre} · ${contar(data.montados, 'montado', 'montados')} · clic para ver y armar el rack`}>
      <span
        className={`relative flex h-12 w-9 flex-col justify-center gap-[3px] rounded-[5px] border-2 bg-zinc-800 px-1 shadow-md dark:bg-zinc-900 ${selected ? 'border-primary ring-4 ring-primary/30' : 'border-zinc-600'}`}
      >
        {ranuras.map((encendida, i) => (
          <span key={i} className={`flex h-[5px] items-center justify-end rounded-[1px] pr-0.5 ${encendida ? 'bg-zinc-600' : 'bg-zinc-700/60'}`}>
            {encendida && <span className="size-[3px] rounded-full bg-emerald-400 shadow-[0_0_3px] shadow-emerald-400" />}
          </span>
        ))}
        {data.montados > 0 && (
          <span className="absolute -top-2 -right-2.5 flex size-4 items-center justify-center rounded-full bg-primary text-[10px] font-semibold text-primary-foreground ring-2 ring-canvas">
            {data.montados}
          </span>
        )}
        {/* Manija oculta: los cables de sus equipos montados llegan aquí. */}
        <Handle
          type="source"
          position={Position.Top}
          className="!size-full !min-w-0 !rounded-md !border-0 !bg-transparent !transform-none !inset-0"
          style={{ pointerEvents: 'none' }}
          isConnectable={false}
        />
      </span>
      <span className="max-w-16 truncate rounded bg-canvas/80 px-0.5 text-[10px] leading-tight font-medium">{data.nombre}</span>
    </div>
  )
})

/** Igual que en el plano: sin posición guardada, en grilla dentro de su ambiente (o arriba si es del área común). */
export function posicionPlano(plano: Plano, indice: Map<number, number>, d: DispositivoPlano): XYPosition {
  if (d.x !== null && d.y !== null) return dentroDelAmbiente(plano, d, { x: d.x, y: d.y })
  return posicionInicial(plano, indice, d.ambiente_id, d.en_area_comun)
}

/** Tamaño del ícono con su nombre: así no se sale del borde del ambiente (puede tapar su título). */
const ICONO = { ancho: 64, alto: 58 }

function dentroDelAmbiente(plano: Plano, d: DispositivoPlano, p: XYPosition): XYPosition {
  const ambiente = d.en_area_comun ? null : plano.ambientes.find((a) => a.id === d.ambiente_id)
  if (!ambiente) return p
  const limitar = (v: number, min: number, max: number) => Math.min(Math.max(v, min), Math.max(min, max))
  return { x: limitar(p.x, 6, ambiente.ancho - ICONO.ancho - 6), y: limitar(p.y, 6, ambiente.alto - ICONO.alto - 6) }
}

/**
 * Equipos montados en un rack del plano → id de ese rack. El rack es un solo ícono: sus equipos no se dibujan
 * y sus cables llegan al rack (el interior se ve en la vista del rack).
 */
export function montadosEnRacks(plano: Plano, equipos: { id: number; rack_id?: number | null }[]): Map<number, number> {
  const racks = new Set(plano.dispositivos.filter((d) => d.montados_count !== null).map((d) => d.id))
  return new Map(equipos.flatMap((e) => (e.rack_id && racks.has(e.rack_id) ? [[e.id, e.rack_id] as const] : [])))
}

/** Id del nodo que dibuja a un equipo: el suyo o el de su rack. */
export const nodoDe = (id: number, enRack: Map<number, number>) => (enRack.has(id) ? `r${enRack.get(id)}` : `d${id}`)

/** Cuántos equipos (sin pasivos) hay montados en cada rack. */
export function cuentaMontados(enRack: Map<number, number>): Map<number, number> {
  const cuenta = new Map<number, number>()
  for (const rack of enRack.values()) cuenta.set(rack, (cuenta.get(rack) ?? 0) + 1)
  return cuenta
}
