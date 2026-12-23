import { useEffect, useRef, useState } from 'react'
import { useReactFlow, useViewport, ViewportPortal, type XYPosition } from '@xyflow/react'
import { X } from 'lucide-react'
import type { Prueba } from '../prueba'

/** Un salto dibujado: por el cable que los une o, si pasa por equipos que no están en el diagrama, en línea recta punteada. */
interface Salto {
  d: string
  inverso: boolean
  fuera: boolean
}

interface Dibujo {
  saltos: Salto[]
  corte: XYPosition | null
}

const VERDE = '#10b981'
const ROJO = '#ef4444'
const SVG = 'http://www.w3.org/2000/svg'

function trazo(d: string) {
  const path = document.createElementNS(SVG, 'path')
  path.setAttribute('d', d)
  return path
}

/**
 * El mensaje de la prueba de conexión sobre el diagrama: un punto va del origen al destino y vuelve; si no llega,
 * se detiene donde se corta y queda una ✕.
 */
export function RecorridoPing({ prueba, nodoDe = (id) => `d${id}` }: { prueba: Prueba; nodoDe?: (id: number) => string }) {
  const { getInternalNode, getEdges, fitView } = useReactFlow()
  // Con el diagrama muy alejado, el recorrido y sus rótulos se agrandan para seguir viéndose.
  const { zoom } = useViewport()
  const escala = Math.max(1, 0.6 / zoom)
  const marca = useRef<HTMLSpanElement>(null)
  const [dibujo, setDibujo] = useState<Dibujo | null>(null)
  const punto = useRef<SVGCircleElement>(null)
  const { resultado: r, vez } = prueba
  // La última función, sin reiniciar la animación en cada render del diagrama.
  const nodoActual = useRef(nodoDe)
  nodoActual.current = nodoDe

  /** Centro del ícono de un equipo, donde llegan sus cables. */
  const centro = (id: string): XYPosition | null => {
    const n = getInternalNode(id)
    if (!n) return null
    const { x, y } = n.internals.positionAbsolute
    return { x: x + (n.measured.width ?? 64) / 2, y: y + 20 }
  }

  useEffect(() => {
    if (!r) {
      setDibujo(null)
      return
    }
    const dom = marca.current?.closest('.react-flow')
    /** Forma del cable entre dos íconos, tal como se ve (curvo, por canaleta o moldeado). */
    const cable = (a: string, b: string): { d: string; inverso: boolean } | null => {
      const arista = getEdges().find((e) => (e.source === a && e.target === b) || (e.source === b && e.target === a))
      const d = arista && dom?.querySelector(`.react-flow__edge[data-id="${CSS.escape(arista.id)}"] .react-flow__edge-path`)?.getAttribute('d')
      return d ? { d, inverso: arista.source !== a } : null
    }

    const saltos: Salto[] = []
    let anterior: string | null = null
    let fuera = false
    for (const c of r.camino) {
      const nodo = nodoActual.current(c.id)
      const p = centro(nodo)
      if (!p) {
        fuera = true
        continue
      }
      if (anterior && anterior !== nodo) {
        const visible = fuera ? null : cable(anterior, nodo)
        const o = centro(anterior)!
        saltos.push(visible ? { ...visible, fuera: false } : { d: `M ${o.x},${o.y} L ${p.x},${p.y}`, inverso: false, fuera: true })
      }
      anterior = nodo
      fuera = false
    }

    // El recorrido completo queda a la vista.
    const visibles = [...new Set([...r.camino.map((c) => c.id), r.corte?.hacia ?? r.camino[0].id].map((id) => nodoActual.current(id)))].filter((id) => getInternalNode(id))
    if (visibles.length) {
      void fitView({ nodes: visibles.map((id) => ({ id })), padding: { top: '70px', right: '70px', bottom: '60px', left: '80px' }, maxZoom: 1.2, duration: 400 })
    }

    let corte: XYPosition | null = null
    if (r.corte) {
      const en = nodoActual.current(r.corte.en)
      const hacia = r.corte.hacia === null ? null : nodoActual.current(r.corte.hacia)
      const entre = hacia && hacia !== en ? cable(en, hacia) : null
      if (entre) {
        const path = trazo(entre.d)
        corte = path.getPointAtLength(path.getTotalLength() / 2)
      } else {
        const p = centro(en) ?? (anterior ? centro(anterior) : null)
        corte = p && { x: p.x + 22, y: p.y - 16 }
      }
    }
    setDibujo({ saltos, corte })

    const caminos = saltos.map((s) => {
      const path = trazo(s.d)
      return { path, largo: path.getTotalLength(), inverso: s.inverso }
    })
    const total = caminos.reduce((t, c) => t + c.largo, 0)
    if (!total || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const dura = Math.min(3500, Math.max(900, total * 3))
    const inicio = performance.now()
    let cuadro = 0
    const avanzar = (ahora: number) => {
      const t = (ahora - inicio) / dura
      const circulo = punto.current
      const fin = r.llega ? 2 : 1
      if (circulo) {
        // De 0 a 1 va; de 1 a 2 vuelve la respuesta.
        let resto = (t <= 1 ? t : Math.max(0, 2 - t)) * total
        let k = 0
        while (k < caminos.length - 1 && resto > caminos[k].largo) resto -= caminos[k++].largo
        const c = caminos[k]
        const en = Math.min(resto, c.largo)
        const p = c.path.getPointAtLength(c.inverso ? c.largo - en : en)
        circulo.setAttribute('cx', String(p.x))
        circulo.setAttribute('cy', String(p.y))
        circulo.style.opacity = t >= fin ? '0' : '1'
      }
      if (t < fin) cuadro = requestAnimationFrame(avanzar)
    }
    cuadro = requestAnimationFrame(avanzar)
    return () => cancelAnimationFrame(cuadro)
    // Se dibuja con cada resultado nuevo o al pedir «Ver de nuevo».
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [r, vez])

  const color = r?.llega ? VERDE : ROJO
  return (
    <ViewportPortal>
      <span ref={marca} hidden />
      {dibujo && (
        <>
          <svg className="pointer-events-none absolute top-0 left-0 size-px overflow-visible" style={{ zIndex: 3 }} aria-hidden>
            {dibujo.saltos.map((s, i) => (
              <path key={i} d={s.d} fill="none" stroke={color} strokeWidth={5 * escala} strokeLinecap="round" strokeDasharray={s.fuera ? `${2 * escala} ${10 * escala}` : undefined} opacity={0.85} />
            ))}
          </svg>
          <svg className="pointer-events-none absolute top-0 left-0 size-px overflow-visible" style={{ zIndex: 2000 }} aria-hidden>
            <circle ref={punto} r={8 * escala} fill={color} stroke="#ffffff" strokeWidth={3 * escala} style={{ opacity: 0 }} />
          </svg>
          {dibujo.corte && (
            <span
              className="pointer-events-none absolute flex size-7 items-center justify-center rounded-full border-2 border-white bg-red-600 text-white shadow-lg"
              style={{ transform: `translate(-50%, -50%) translate(${dibujo.corte.x}px, ${dibujo.corte.y}px) scale(${escala})`, zIndex: 2001 }}
            >
              <X className="size-4" strokeWidth={3} aria-label="Aquí se corta" />
            </span>
          )}
        </>
      )}
      {([['Desde', prueba.origen], ['Hacia', prueba.destino]] as const).map(([texto, e]) => {
        const p = e?.id ? centro(nodoDe(e.id)) : null
        return (
          p && (
            <span
              key={texto}
              className="pointer-events-none absolute rounded-full bg-primary px-2 py-0.5 text-[10px] leading-none font-semibold text-primary-foreground shadow"
              style={{ transform: `translate(-50%, -100%) translate(${p.x}px, ${p.y - 24}px) scale(${escala})`, transformOrigin: 'bottom', zIndex: 2002 }}
            >
              {texto}
            </span>
          )
        )
      })}
    </ViewportPortal>
  )
}
