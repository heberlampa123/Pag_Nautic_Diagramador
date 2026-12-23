import { useLayoutEffect, useState, type RefObject } from 'react'
import { Palette, Tag, Unplug } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { CARAS, type PuertoDisponible } from '@/funcionalidades/conexiones/tipos'
import { aspectoCable, type ColorPor } from '@/funcionalidades/vlans/colores'
import type { CableAColorear } from '@/funcionalidades/vlans/componentes/DialogoColorCable'
import type { PuertoConVlan } from '@/funcionalidades/vlans/componentes/DialogoVlanPuerto'
import { textoVlanCable } from '@/funcionalidades/vlans/tipos'
import type { ConexionAQuitar } from './DialogoQuitarConexion'

/** Puerto con cable señalado en el frente del rack. */
export interface PuertoVisto {
  equipo: string
  equipoId: number
  puerto: PuertoDisponible
  puedeVlan: boolean
}

interface Trazo {
  id: number
  ruta: string
  /** Extremos dentro del rack: uno si el cable sale a otro lugar, dos si va a otro equipo montado. */
  puntas: { x: number; y: number }[]
  rotulo: { x: number; y: number }
}

const ANCHO_ROTULO = 248
const ALTO_ROTULO = 48
/** La mitad del alto de un puerto (h-6). */
const MEDIO_PUERTO = 12

/** Mide dónde están los puertos en pantalla y traza cada cable: curvo hacia la derecha, o hasta su rótulo si sale del rack. */
function trazar(caja: HTMLElement, puerto: PuertoDisponible): Trazo[] {
  const marco = caja.getBoundingClientRect()
  const centro = (el: Element) => {
    const r = el.getBoundingClientRect()
    return { x: r.left - marco.left + r.width / 2, y: r.top - marco.top + r.height / 2 }
  }
  const propio = caja.querySelector(`[data-puerto="${puerto.id}"]`)
  if (!propio) return []
  const centroPropio = centro(propio)
  // El cable sale por el borde del puerto, para no tapar su número.
  const borde = (p: { x: number; y: number }, abajo: boolean) => ({ x: p.x, y: p.y + (abajo ? MEDIO_PUERTO : -MEDIO_PUERTO) })
  const tope = marco.width - ANCHO_ROTULO - 4
  const trazos = puerto.conexiones.map((c): Trazo => {
    const otro = [...caja.querySelectorAll(`[data-conexiones~="${c.id}"]`)].find((el) => el !== propio)
    if (otro) {
      const centroOtro = centro(otro)
      const baja = centroOtro.y >= centroPropio.y
      const a = borde(centroPropio, baja)
      const b = borde(centroOtro, !baja)
      const x = Math.min(Math.max(a.x, b.x) + 50 + Math.abs(b.y - a.y) * 0.35, marco.width - 12)
      return {
        id: c.id,
        ruta: `M${a.x} ${a.y} C${x} ${a.y} ${x} ${b.y} ${b.x} ${b.y}`,
        puntas: [a, b],
        rotulo: { x: Math.min((a.x + b.x + 6 * x) / 8 + 10, tope), y: (a.y + b.y) / 2 - ALTO_ROTULO / 2 },
      }
    }
    const a = borde(centroPropio, true)
    const y = Math.min(a.y + 30, marco.height - ALTO_ROTULO)
    return { id: c.id, ruta: '', puntas: [a], rotulo: { x: Math.min(a.x + 90, tope), y: y - ALTO_ROTULO / 2 } }
  })
  // Los rótulos no se tapan entre sí (un patch panel tiene un cable por cada cara).
  trazos.sort((p, q) => p.rotulo.y - q.rotulo.y)
  trazos.forEach((t, i) => {
    if (i > 0) t.rotulo.y = Math.max(t.rotulo.y, trazos[i - 1].rotulo.y + ALTO_ROTULO + 4)
  })
  for (const t of trazos) {
    if (t.ruta) continue
    const [a] = t.puntas
    const fin = { x: t.rotulo.x, y: t.rotulo.y + ALTO_ROTULO / 2 }
    t.ruta = `M${a.x} ${a.y} C${a.x} ${fin.y} ${a.x} ${fin.y} ${fin.x} ${fin.y}`
  }
  return trazos
}

/**
 * Cables del puerto señalado, dibujados sobre el frente del rack de puerto a puerto. Si el otro extremo no está en el
 * rack, el cable termina en un rótulo con su destino. Fijado con un clic, el rótulo permite desconectarlo.
 */
export function CablesRack({
  caja,
  visto,
  fijo,
  colorPor,
  alQuitar,
  alColorear,
  alCambiarVlan,
}: {
  /** Contenido que se desplaza, con los puertos marcados con data-puerto y data-conexiones. */
  caja: RefObject<HTMLDivElement | null>
  visto: PuertoVisto
  fijo: boolean
  colorPor: ColorPor
  alQuitar?: (c: ConexionAQuitar) => void
  alColorear?: (c: CableAColorear) => void
  alCambiarVlan: (p: PuertoConVlan) => void
}) {
  const { equipo, equipoId, puerto, puedeVlan } = visto
  const [trazos, setTrazos] = useState<Trazo[]>([])

  useLayoutEffect(() => {
    const el = caja.current
    if (!el) return
    const medir = () => setTrazos(trazar(el, puerto))
    medir()
    // Cambia de ancho al abrir la configuración de un equipo, y de alto al montar o cargar puertos.
    const observador = new ResizeObserver(medir)
    observador.observe(el)
    // En pantallas angostas los puertos de un equipo se desplazan hacia los lados.
    el.addEventListener('scroll', medir, true)
    return () => {
      observador.disconnect()
      el.removeEventListener('scroll', medir, true)
    }
  }, [caja, puerto])

  // Al fijarlo, si el otro extremo quedó fuera de la vista y ambos caben, se desplaza el rack para mostrarlos.
  useLayoutEffect(() => {
    const el = caja.current
    const ventana = el?.parentElement
    if (!fijo || !el || !ventana) return
    const ys = trazar(el, puerto).flatMap((t) => [...t.puntas.map((p) => p.y), t.rotulo.y, t.rotulo.y + ALTO_ROTULO])
    const desde = Math.min(...ys) - 24
    const hasta = Math.max(...ys) + 24
    if (!ys.length || hasta - desde > ventana.clientHeight) return
    const arriba = ventana.scrollTop
    if (desde < arriba) ventana.scrollTo({ top: desde, behavior: 'smooth' })
    else if (hasta > arriba + ventana.clientHeight) ventana.scrollTo({ top: hasta - ventana.clientHeight, behavior: 'smooth' })
  }, [caja, puerto, fijo])

  const colorDe = (id: number) => aspectoCable({ ...puerto.conexiones.find((c) => c.id === id), medio: puerto.medio }, colorPor).color
  return (
    <div className="pointer-events-none absolute inset-0 z-10">
      <svg className="absolute inset-0 size-full overflow-visible" aria-hidden>
        {trazos.map((t) => {
          const color = colorDe(t.id)
          return (
          <g key={`${puerto.id}-${t.id}`} fill="none" strokeLinecap="round">
            <path className="cable-rack" d={t.ruta} pathLength={1} stroke="#fff" strokeWidth={7} />
            <path className="cable-rack" d={t.ruta} pathLength={1} stroke={color} strokeWidth={3.5} />
            {t.puntas.map((p, i) => (
              <circle key={i} cx={p.x} cy={p.y} r={3.5} fill={color} stroke="#fff" strokeWidth={1.5} />
            ))}
            <circle r={3} fill="#fff" stroke={color} strokeWidth={1.5} className="motion-reduce:hidden">
              <animateMotion dur="1.6s" repeatCount="indefinite" path={t.ruta} />
            </circle>
          </g>
          )
        })}
      </svg>
      {trazos.map((t) => {
        const c = puerto.conexiones.find((x) => x.id === t.id)
        if (!c) return null
        const [nombre, ...resto] = (c.hacia ?? 'Otro equipo').split(' · ')
        return (
          <div
            key={t.id}
            className={`absolute flex items-center gap-1 rounded-md border bg-popover px-2 text-[11px] leading-tight text-popover-foreground shadow-md ${fijo ? 'pointer-events-auto' : ''}`}
            style={{ left: t.rotulo.x, top: t.rotulo.y, width: ANCHO_ROTULO, height: ALTO_ROTULO, borderLeft: `4px solid ${colorDe(t.id)}` }}
            onClick={(e) => e.stopPropagation()}
          >
            <span className="min-w-0 flex-1" title={c.hacia ?? undefined}>
              <span className="block truncate font-medium">{nombre}</span>
              <span className="block truncate text-muted-foreground">
                {resto.join(' · ')}
                {puerto.conexiones.length > 1 && ` · por la cara ${CARAS[c.cara].toLowerCase()}`}
              </span>
              {c.vlan && <span className={`block truncate ${c.vlan.conflicto ? 'text-destructive' : ''}`}>{textoVlanCable(c.vlan)}</span>}
            </span>
            {fijo && puedeVlan && puerto.admite_vlan && (
              <Button
                variant="ghost"
                size="icon-xs"
                title="VLAN del puerto"
                aria-label={`VLAN del puerto ${puerto.nombre}`}
                onClick={() => alCambiarVlan({ dispositivo: { id: equipoId, nombre: equipo }, id: puerto.id, nombre: puerto.nombre, vlan: puerto.vlan })}
              >
                <Tag />
              </Button>
            )}
            {fijo && alColorear && (
              <Button
                variant="ghost"
                size="icon-xs"
                title="Color del cable"
                aria-label={`Color del cable hacia ${c.hacia ?? 'otro equipo'}`}
                onClick={() => alColorear({ titulo: `${equipo} ${puerto.nombre} ↔ ${c.hacia ?? 'otro equipo'}`, cables: [{ id: c.id, color: c.color }] })}
              >
                <Palette />
              </Button>
            )}
            {fijo && alQuitar && (
              <Button
                variant="ghost"
                size="icon-xs"
                className="text-destructive"
                title="Desconectar"
                aria-label={`Desconectar de ${c.hacia ?? 'otro equipo'}`}
                onClick={() => alQuitar({ titulo: `${equipo} ${puerto.nombre} ↔ ${c.hacia ?? 'otro equipo'}`, cables: [c.id] })}
              >
                <Unplug />
              </Button>
            )}
          </div>
        )
      })}
    </div>
  )
}
