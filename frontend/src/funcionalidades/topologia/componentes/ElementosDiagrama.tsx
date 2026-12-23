import { memo, useEffect, useRef, useState } from 'react'
import { Minus, Palette, Plus, Spline } from 'lucide-react'
import {
  BaseEdge,
  EdgeLabelRenderer,
  Handle,
  Position,
  useReactFlow,
  useViewportStore,
  type Edge,
  type EdgeProps,
  type Node,
  type NodeProps,
  type XYPosition,
} from '@xyflow/react'
import { MenuContextual, OpcionMenu } from '@/componentes/comunes/MenuContextual'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'
import type { EnlaceInalambrico, OrigenIp } from '../tipos'
import { IpNodo } from './IpNodo'

export type NodoEquipo = Node<
  {
    nombre: string
    icono: string
    tipo: string
    estado: EstadoDispositivo
    externo: boolean
    visible: boolean
    /** Hay un cable elegido: clic en el equipo abre sus puertos. */
    cableando?: boolean
    ip?: string | null
    ipOrigen?: OrigenIp | null
  },
  'equipo'
>
export type AristaCable = Edge<
  {
    color: string
    punteada: boolean
    /** Grosor de la línea (2 si no se indica). */
    ancho?: number
    /** Desplazamiento para separar cables paralelos entre los mismos equipos. */
    desplazamiento: number
    etiquetaOrigen: string | null
    etiquetaDestino: string | null
    resaltado: boolean
    /** Por canaleta: tramos horizontales y verticales en vez de una curva directa. */
    ortogonal?: boolean
    /** Puntos de quiebre puestos a mano: el cable pasa por ellos en tramos rectos. */
    puntos?: XYPosition[]
    /** Presente si se puede moldear: clic derecho en el cable o en un punto abre el menú; los puntos se arrastran. */
    alMoldear?: (enlace: string, puntos: XYPosition[]) => void
    /** Presente si se puede cambiar el color del cable (clic derecho). */
    alColorear?: (enlace: string) => void
    /** Conexión Wi-Fi: sin luces de enlace. */
    inalambrico?: boolean
    /** Se sigue otro cable: este se ve tenue. */
    atenuado?: boolean
  },
  'cable'
>

/** Color por medio (análisis 10.1). */
export const COLOR_MEDIO: Record<string, string> = {
  cobre: '#2563eb',
  fibra: '#ea580c',
  consola: '#64748b',
  inalambrico: '#9333ea',
  virtual: '#64748b',
}

/**
 * Clientes conectados por Wi-Fi: línea punteada morada del cliente a su router o AP, sin puertos.
 * Con etiquetas, la interfaz del cliente y el SSID junto al AP.
 */
export function aristasWifi(enlaces: EnlaceInalambrico[] | undefined, etiquetas: boolean, nodo: (id: number) => string = (id) => `d${id}`): AristaCable[] {
  return (enlaces ?? []).map((e) => ({
    id: `w${e.id}`,
    type: 'cable',
    source: nodo(e.cliente_id),
    target: nodo(e.ap_id),
    selectable: false,
    zIndex: 1,
    data: {
      color: COLOR_MEDIO.inalambrico,
      punteada: true,
      inalambrico: true,
      desplazamiento: 0,
      etiquetaOrigen: etiquetas ? e.interfaz : null,
      etiquetaDestino: etiquetas ? e.ssid : null,
      resaltado: false,
    },
  }))
}

/** Mantenimiento o avería: borde de color (RN-45). */
const BORDE_ESTADO: Partial<Record<EstadoDispositivo, string>> = {
  en_mantenimiento: 'border-amber-500',
  averiado: 'border-red-600',
  en_almacen: 'border-dashed border-muted-foreground',
}

const MANIJA = '!size-full !min-w-0 !rounded-md !border-0 !bg-transparent !transform-none !inset-0 !pointer-events-none'

export const Equipo = memo(function Equipo({ data, selected }: NodeProps<NodoEquipo>) {
  const Icono = iconoDeTipo(data.icono)
  const tono = tonoDeTipo(data.icono)
  return (
    <div className={`flex w-16 flex-col items-center gap-0.5 ${data.externo ? 'opacity-50' : ''}`} title={`${data.nombre} · ${data.tipo}`}>
      <span
        className={`relative flex size-10 items-center justify-center rounded-xl border-2 shadow-sm ${tono.fondo} ${
          selected ? 'border-primary' : (BORDE_ESTADO[data.estado] ?? 'border-border')
        } ${data.cableando ? 'cursor-crosshair' : ''}`}
      >
        <Icono className={`size-6 ${tono.icono}`} aria-hidden />
        <Handle type="source" position={Position.Top} className={MANIJA} isConnectable={false} />
      </span>
      <span className={`max-w-16 truncate rounded bg-canvas/80 px-0.5 text-[10px] leading-tight font-medium ${data.visible ? '' : 'italic'}`}>{data.nombre}</span>
      <IpNodo ip={data.ip} origen={data.ipOrigen} className="-mt-0.5 text-[9px]" />
    </div>
  )
})

interface Menu {
  /** Dónde se abrió, en pantalla y en el diagrama. */
  x: number
  y: number
  lugar: XYPosition
  /** Punto sobre el que se abrió; null: sobre el cable. */
  punto: number | null
}

/** Menú contextual del cable (clic derecho). */
function MenuCable({
  menu,
  hayPuntos,
  alCerrar,
  alAgregar,
  alEliminar,
  alEnderezar,
  alColorear,
}: {
  menu: Menu
  hayPuntos: boolean
  alCerrar: () => void
  alAgregar: () => void
  alEliminar: () => void
  alEnderezar: () => void
  alColorear?: () => void
}) {
  const opciones = [
    menu.punto === null ? { texto: 'Agregar punto aquí', icono: Plus, accion: alAgregar } : { texto: 'Eliminar punto', icono: Minus, accion: alEliminar },
    ...(hayPuntos ? [{ texto: 'Enderezar cable', icono: Spline, accion: alEnderezar }] : []),
    ...(alColorear ? [{ texto: 'Cambiar color', icono: Palette, accion: alColorear }] : []),
  ]
  return (
    <MenuContextual x={menu.x} y={menu.y} nombre="Opciones del cable" alCerrar={alCerrar}>
      {opciones.map(({ texto, icono, accion }) => (
        <OpcionMenu
          key={texto}
          texto={texto}
          icono={icono}
          onClick={() => {
            accion()
            alCerrar()
          }}
        />
      ))}
    </MenuContextual>
  )
}

/** Distancia de p al tramo a–b. */
function distanciaTramo(p: XYPosition, a: XYPosition, b: XYPosition) {
  const dx = b.x - a.x
  const dy = b.y - a.y
  const largo = dx * dx + dy * dy
  const t = largo ? Math.max(0, Math.min(1, ((p.x - a.x) * dx + (p.y - a.y) * dy) / largo)) : 0
  return Math.hypot(p.x - (a.x + t * dx), p.y - (a.y + t * dy))
}

/** Lado del cuadro de un punto y de la zona invisible que lo rodea para tomarlo, en píxeles de pantalla. */
const PUNTO = { cuadro: 12, minimo: 9, zona: 22 }
/** Píxeles que debe moverse el puntero para que sea un arrastre y no un clic. */
const UMBRAL_ARRASTRE = 3

const CLASE_PUNTO = 'nodrag nopan pointer-events-auto absolute touch-none select-none'
const estiloPunto = (p: XYPosition, lado: number, zIndex: number) => ({ left: p.x - lado / 2, top: p.y - lado / 2, width: lado, height: lado, zIndex })

interface Toma {
  indice: number
  puntero: number
  /** Dónde se presionó, en pantalla. */
  x: number
  y: number
  /** Del puntero al centro del punto: se conserva para que no salte al tomarlo. */
  desfase: XYPosition
  movido: boolean
  puntos: XYPosition[]
}

/**
 * Curva suave entre los centros; los cables paralelos se separan con su desplazamiento.
 * Con puntos de quiebre, el cable pasa por ellos en tramos rectos y cada punto se puede arrastrar.
 * Clic derecho en el cable: agregar un punto o enderezarlo; en un punto: eliminarlo.
 */
export const Cable = memo(function Cable({ id, sourceX, sourceY, targetX, targetY, data, selected }: EdgeProps<AristaCable>) {
  const { screenToFlowPosition } = useReactFlow()
  const moldeable = !!data?.alMoldear
  const puntosGuardados = data?.puntos ?? []
  // Zoom por pasos: los puntos conservan un tamaño cómodo al alejar, sin redibujar los cables en cada cuadro.
  const zoom = useViewportStore((e) => (moldeable && puntosGuardados.length ? 2 ** (Math.round(Math.log2(e.transform[2]) * 2) / 2) : 1))
  const toma = useRef<Toma | null>(null)
  const [tomado, setTomado] = useState<number | null>(null)
  // Forma mientras se arrastra y, al soltar, hasta que llega la guardada (sin volver un instante a la anterior).
  const [forma, setForma] = useState<XYPosition[] | null>(null)
  const [recibidos, setRecibidos] = useState(data?.puntos)
  if (recibidos !== data?.puntos) {
    setRecibidos(data?.puntos)
    if (tomado === null) setForma(null)
  }
  // Si deja de poder moldearse a mitad de un arrastre (otro modo), se descarta.
  useEffect(() => {
    if (moldeable) return
    toma.current = null
    setTomado(null)
    setForma(null)
  }, [moldeable])
  const [menu, setMenu] = useState<Menu | null>(null)
  const puntos = forma ?? puntosGuardados
  // Centro del ícono (40 px): el cable apunta ahí y pasa por debajo.
  const sy = sourceY + 20
  const ty = targetY + 20
  const dx = targetX - sourceX
  const dy = ty - sy
  const largo = Math.hypot(dx, dy) || 1
  const d = data?.desplazamiento ?? 0
  const cx = (sourceX + targetX) / 2 - (dy / largo) * d
  const cy = (sy + ty) / 2 + (dx / largo) * d
  // Por canaleta: baja o sube hasta una línea intermedia (separada en los paralelos), cruza y llega.
  const medio = (sy + ty) / 2 + d
  const inicio = { x: sourceX, y: sy }
  const fin = { x: targetX, y: ty }
  const tramos: XYPosition[] | null = puntos.length
    ? [inicio, ...puntos, fin]
    : data?.ortogonal
      ? [inicio, { x: sourceX, y: medio }, { x: targetX, y: medio }, fin]
      : null
  const ruta = tramos ? `M ${tramos.map((p) => `${p.x},${p.y}`).join(' L ')}` : `M ${sourceX},${sy} Q ${cx},${cy} ${targetX},${ty}`
  const punto = (t: number) => {
    if (!tramos)
      return {
        x: (1 - t) * (1 - t) * sourceX + 2 * (1 - t) * t * cx + t * t * targetX,
        y: (1 - t) * (1 - t) * sy + 2 * (1 - t) * t * cy + t * t * ty,
      }
    // Punto a la fracción t del recorrido total de los tramos.
    const largos = tramos.slice(1).map((p, i) => Math.hypot(p.x - tramos[i].x, p.y - tramos[i].y))
    let resto = t * largos.reduce((a, b) => a + b, 0)
    for (let i = 0; i < largos.length; i++) {
      if (resto <= largos[i] || i === largos.length - 1) {
        const f = largos[i] ? Math.min(resto / largos[i], 1) : 0
        return { x: tramos[i].x + (tramos[i + 1].x - tramos[i].x) * f, y: tramos[i].y + (tramos[i + 1].y - tramos[i].y) * f }
      }
      resto -= largos[i]
    }
    return fin
  }
  const normal = data?.ancho ?? 2
  const ancho = data?.resaltado ? 5 : selected || tomado !== null ? normal + 2 : normal

  /** Un punto nuevo, en el tramo más cercano al lugar elegido. */
  function agregarPunto(p: XYPosition) {
    if (!data?.alMoldear) return
    const recorrido = [inicio, ...puntos, fin]
    let mejor = 0
    let menor = Infinity
    for (let i = 0; i < recorrido.length - 1; i++) {
      const dist = distanciaTramo(p, recorrido[i], recorrido[i + 1])
      if (dist < menor) {
        menor = dist
        mejor = i
      }
    }
    const nuevos = [...puntos]
    nuevos.splice(mejor, 0, { x: Math.round(p.x), y: Math.round(p.y) })
    data.alMoldear(id, nuevos)
  }

  function abrirMenu(e: React.MouseEvent, punto: number | null) {
    if (!data?.alMoldear) return
    e.preventDefault()
    e.stopPropagation()
    setMenu({ x: e.clientX, y: e.clientY, lugar: screenToFlowPosition({ x: e.clientX, y: e.clientY }), punto })
  }

  /**
   * Arrastre de un punto: el puntero queda capturado hasta soltarlo, así el navegador no lo corta
   * y pasar por encima de otros cables o puntos no lo cambia.
   */
  function tomar(i: number, e: React.PointerEvent<HTMLDivElement>) {
    if (!moldeable || e.button !== 0 || toma.current) return
    e.preventDefault()
    e.stopPropagation()
    ;(e.target as Element).setPointerCapture(e.pointerId)
    const p = screenToFlowPosition({ x: e.clientX, y: e.clientY })
    toma.current = {
      indice: i,
      puntero: e.pointerId,
      x: e.clientX,
      y: e.clientY,
      desfase: { x: puntos[i].x - p.x, y: puntos[i].y - p.y },
      movido: false,
      puntos: [...puntos],
    }
    setTomado(i)
  }
  function mover(e: React.PointerEvent<HTMLDivElement>) {
    const t = toma.current
    if (!t || e.pointerId !== t.puntero) return
    if (!t.movido && Math.hypot(e.clientX - t.x, e.clientY - t.y) < UMBRAL_ARRASTRE) return
    t.movido = true
    const p = screenToFlowPosition({ x: e.clientX, y: e.clientY })
    const nuevo = { x: Math.round(p.x + t.desfase.x), y: Math.round(p.y + t.desfase.y) }
    t.puntos = t.puntos.map((q, j) => (j === t.indice ? nuevo : q))
    setForma(t.puntos)
  }
  function soltar(e: React.PointerEvent<HTMLDivElement>, guardar: boolean) {
    const t = toma.current
    if (!t || e.pointerId !== t.puntero) return
    toma.current = null
    setTomado(null)
    const cambio = t.puntos.length !== puntosGuardados.length || t.puntos.some((q, j) => q.x !== puntosGuardados[j].x || q.y !== puntosGuardados[j].y)
    if (guardar && t.movido && cambio) data?.alMoldear?.(id, t.puntos)
    else setForma(null)
  }

  return (
    <g className="transition-opacity" opacity={data?.atenuado ? 0.12 : 1}>
      <BaseEdge
        id={id}
        path={ruta}
        interactionWidth={16}
        style={{ stroke: data?.color ?? '#64748b', strokeWidth: ancho, strokeDasharray: data?.punteada ? '6 4' : undefined }}
      />
      {moldeable && (
        <path d={ruta} fill="none" stroke="transparent" strokeWidth={14} className="nopan" onContextMenu={(e) => abrirMenu(e, null)} />
      )}
      {/* Luces de enlace en cada extremo (ámbar: faltan datos del cable). */}
      {!data?.inalambrico && [punto(0.14), punto(0.86)].map((p, i) => (
        <circle
          key={i}
          cx={p.x}
          cy={p.y}
          r={4}
          fill={data?.punteada ? '#f59e0b' : '#22c55e'}
          stroke="#ffffff"
          strokeWidth={1}
          className="pointer-events-none"
          data-no-exportar
        />
      ))}
      {(moldeable || (data?.etiquetaOrigen ?? data?.etiquetaDestino)) && (
        <EdgeLabelRenderer>
          {[
            [data?.etiquetaOrigen, punto(0.22)],
            [data?.etiquetaDestino, punto(0.78)],
          ].map(
            ([texto, p], i) =>
              texto && (
                <span
                  key={i}
                  className="nodrag nopan pointer-events-none absolute rounded bg-background/90 px-1 text-[10px] shadow-sm"
                  style={{ transform: `translate(-50%, -50%) translate(${(p as XYPosition).x}px, ${(p as XYPosition).y}px)` }}
                >
                  {texto as string}
                </span>
              ),
          )}
          {/* Puntos de quiebre: arrastrar para mover; clic derecho para eliminar. */}
          {moldeable &&
            puntos.map((p, i) => (
              <div
                key={i}
                title="Arrastre para mover · clic derecho para eliminar"
                data-no-exportar
                className="group/punto contents"
                onPointerDown={(e) => tomar(i, e)}
                onPointerMove={mover}
                onPointerUp={(e) => soltar(e, true)}
                onLostPointerCapture={(e) => soltar(e, true)}
                onPointerCancel={(e) => soltar(e, false)}
                onContextMenu={(e) => abrirMenu(e, i)}
              >
                {/* Zona para tomarlo, más amplia que el cuadro. Con left y top, no con transform: los efectos de tamaño moverían el punto. */}
                <div
                  className={`${CLASE_PUNTO} ${tomado === i ? 'cursor-grabbing' : 'cursor-grab'}`}
                  style={estiloPunto(p, Math.max(PUNTO.zona / zoom, PUNTO.cuadro), 3000)}
                />
                {/* El cuadro va sobre las zonas de los puntos vecinos: se toma siempre el que se ve bajo el cursor. */}
                <div
                  className={`${CLASE_PUNTO} border border-foreground ${
                    tomado === i ? 'cursor-grabbing bg-primary' : 'cursor-grab bg-card group-hover/punto:bg-primary'
                  }`}
                  style={estiloPunto(p, Math.max(PUNTO.cuadro, PUNTO.minimo / zoom), 3001)}
                />
              </div>
            ))}
        </EdgeLabelRenderer>
      )}
      {menu && data?.alMoldear && (
        <MenuCable
          menu={menu}
          hayPuntos={puntos.length > 0}
          alCerrar={() => setMenu(null)}
          alAgregar={() => agregarPunto(menu.lugar)}
          alEliminar={() => menu.punto !== null && data.alMoldear?.(id, puntos.filter((_, j) => j !== menu.punto))}
          alEnderezar={() => data.alMoldear?.(id, [])}
          alColorear={data.alColorear && (() => data.alColorear?.(id))}
        />
      )}
    </g>
  )
})
