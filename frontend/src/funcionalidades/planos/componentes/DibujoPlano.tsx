import { memo } from 'react'
import type { Node, NodeProps } from '@xyflow/react'
import { grosor, limites, puntoEn, trazoMuros, type Abertura, type Dibujo, type Escalera, type Muro } from '../dibujo'

const TINTA = 'stroke-slate-700 dark:stroke-slate-300'

/** Puerta con su arco de apertura, o ventana de doble línea, en el hueco del muro. */
export function SimboloAbertura({ muro, abertura: a, className = TINTA }: { muro: Muro; abertura: Abertura; className?: string }) {
  const c = puntoEn(muro, a.centro)
  const angulo = (Math.atan2(muro.y2 - muro.y1, muro.x2 - muro.x1) * 180) / Math.PI
  const g = grosor(muro)
  const m = a.ancho / 2
  return (
    <g transform={`translate(${c.x} ${c.y}) rotate(${angulo})`} className={className} fill="none">
      {a.tipo === 'ventana' ? (
        <>
          <rect x={-m} y={-g / 2} width={a.ancho} height={g} strokeWidth={1.2} className="fill-sky-200/60 dark:fill-sky-800/60" />
          <path d={`M${-m} 0H${m}`} strokeWidth={1.2} />
        </>
      ) : (
        <g transform={`scale(${a.giro & 1 ? -1 : 1} ${a.giro & 2 ? -1 : 1})`}>
          <path d={`M${-m} 0V${-a.ancho}`} strokeWidth={2.4} />
          <path d={`M${-m} ${-a.ancho}A${a.ancho} ${a.ancho} 0 0 1 ${m} 0`} strokeWidth={1} />
        </g>
      )}
    </g>
  )
}

/** Escalera en U vista desde arriba: dos tramos de peldaños a los lados de una baranda y el descanso al fondo. */
export function SimboloEscalera({ escalera: e, className = TINTA }: { escalera: Escalera; className?: string }) {
  const ancho = e.giro % 2 ? e.alto : e.ancho
  const largo = e.giro % 2 ? e.ancho : e.alto
  const [x, y] = [-ancho / 2, -largo / 2]
  const baranda = Math.min(8, ancho / 8)
  const tramo = (ancho - baranda) / 2
  const descanso = Math.min(tramo, largo * 0.3)
  const peldanos = Math.max(3, Math.round((largo - descanso) / 11))
  const lineas = Array.from({ length: peldanos }, (_, i) => {
    const alto = y + descanso + (i * (largo - descanso)) / peldanos
    return `M${x} ${alto}h${tramo}M${baranda / 2} ${alto}h${tramo}`
  })
  return (
    <g transform={`translate(${e.x + e.ancho / 2} ${e.y + e.alto / 2}) rotate(${e.giro * 90})`} className={className} fill="none" strokeWidth={1.2}>
      <rect x={x} y={y} width={ancho} height={largo} strokeWidth={2} className="fill-canvas/60" />
      <path d={lineas.join('')} opacity={0.7} />
      <rect x={-baranda / 2} y={y + descanso - baranda / 2} width={baranda} height={largo - descanso + baranda / 2} strokeWidth={1.4} />
    </g>
  )
}

/** Todo el dibujo, para poner dentro de un <svg> con las unidades del plano. */
export const TrazosDibujo = memo(function TrazosDibujo({ dibujo }: { dibujo: Dibujo }) {
  const muros = new Map(dibujo.muros.map((m) => [m.id, m]))
  return (
    <>
      {dibujo.escaleras.map((e) => (
        <SimboloEscalera key={e.id} escalera={e} />
      ))}
      <path d={trazoMuros(dibujo)} className="fill-slate-700 dark:fill-slate-300" />
      {dibujo.aberturas.map((a) => {
        const muro = muros.get(a.muro)
        return muro && <SimboloAbertura key={a.id} muro={muro} abertura={a} />
      })}
    </>
  )
})

export type NodoDibujo = Node<{ dibujo: Dibujo }, 'dibujo'>

/** El dibujo dentro de un diagrama: debajo de los ambientes y equipos, y sin recibir el puntero. */
export function nodoDibujo(dibujo: Dibujo): NodoDibujo {
  const l = limites(dibujo)
  return {
    id: 'dibujo',
    type: 'dibujo',
    position: { x: l.x, y: l.y },
    width: l.ancho,
    height: l.alto,
    selectable: false,
    draggable: false,
    focusable: false,
    zIndex: -5,
    className: 'pointer-events-none!',
    data: { dibujo },
  }
}

export const DibujoPlano = memo(function DibujoPlano({ data }: NodeProps<NodoDibujo>) {
  const l = limites(data.dibujo)
  return (
    <svg viewBox={`${l.x} ${l.y} ${l.ancho} ${l.alto}`} width={l.ancho} height={l.alto} className="block" role="img" aria-label="Plano del piso">
      <TrazosDibujo dibujo={data.dibujo} />
    </svg>
  )
})
