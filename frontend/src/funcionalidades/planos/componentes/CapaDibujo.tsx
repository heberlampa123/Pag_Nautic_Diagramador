import { useMemo, useRef, useState, type PointerEvent } from 'react'
import { useReactFlow, useViewport, ViewportPortal } from '@xyflow/react'
import {
  ajustar,
  ANCHO_INICIAL,
  encajar,
  ESCALERA_INICIAL,
  extremos,
  grosor,
  muroCercano,
  moverMuro,
  moverPunta,
  puntoEn,
  rectangulo,
  siguienteId,
  type Abertura,
  type Dibujo,
  type Muro,
  type Punto,
} from '../dibujo'
import type { EditorDibujo } from '../editorDibujo'
import { SimboloAbertura, SimboloEscalera, TrazosDibujo } from './DibujoPlano'

const LIENZO = 40000
const MARCA = 'stroke-primary'
const MARCA_BORRAR = 'stroke-red-500'

/** Un arrastre en curso: cómo queda el dibujo con el puntero en ese punto. */
interface Arrastre {
  desde: Punto
  base: Dibujo
  aplicar: (base: Dibujo, p: Punto, delta: Punto) => Dibujo
  movido: boolean
}

/** Lienzo del editor, encima del plano: recibe el puntero según la herramienta y muestra lo que se va a dibujar. */
export function CapaDibujo({ editor, guias }: { editor: EditorDibujo; guias: Punto[] }) {
  const { screenToFlowPosition } = useReactFlow()
  const { zoom } = useViewport()
  const { dibujo, herramienta, elegido, serie, cambiar, setElegido, setSerie, usar, eliminar } = editor
  const [cursor, setCursor] = useState<{ p: Punto; libre: boolean } | null>(null)
  /** El dibujo mientras se arrastra: se guarda en el historial al soltar. */
  const [vivo, setVivo] = useState<Dibujo | null>(null)
  const arrastre = useRef<Arrastre | null>(null)
  /** Pieza bajo la goma. */
  const [porBorrar, setPorBorrar] = useState<number | null>(null)
  const [esquina, setEsquina] = useState<Punto | null>(null)

  const visible = vivo ?? editor.prueba ?? dibujo
  const muros = useMemo(() => new Map(visible.muros.map((m) => [m.id, m])), [visible])
  const px = 1 / zoom
  const ayudas = { guias, tolerancia: 10 * px }
  const borrando = herramienta === 'borrar'
  const dibujandoPieza = herramienta !== 'elegir' && !borrando
  const trazando = herramienta === 'exterior' || herramienta === 'interior'
  const abriendo = herramienta === 'puerta' || herramienta === 'ventana'
  const punto = (e: PointerEvent) => screenToFlowPosition({ x: e.clientX, y: e.clientY }, { snapToGrid: false })

  const ajustado = cursor && trazando ? ajustar(cursor.p, { ...ayudas, muros: dibujo.muros }, serie?.ultimo, cursor.libre) : null
  const muroNuevo = (d: Dibujo, a: Punto, b: Punto): Muro => ({
    id: siguienteId(d),
    x1: a.x,
    y1: a.y,
    x2: b.x,
    y2: b.y,
    exterior: herramienta === 'exterior',
  })

  function aberturaEn(p: Punto): Abertura | null {
    if (!abriendo) return null
    const cerca = muroCercano(dibujo.muros, p, 24 * px)
    return cerca && encajar(dibujo, cerca.muro, { id: siguienteId(dibujo), tipo: herramienta, centro: cerca.centro, ancho: ANCHO_INICIAL[herramienta], giro: 0 })
  }
  const fantasma = cursor && aberturaEn(cursor.p)

  function alPresionar(e: PointerEvent<SVGRectElement>) {
    if (e.button !== 0) return
    const p = punto(e)
    if (!dibujandoPieza) return setElegido(null)
    if (trazando) {
      const q = ajustar(p, { ...ayudas, muros: dibujo.muros }, serie?.ultimo, e.shiftKey)
      if (!serie) return setSerie({ inicio: q, ultimo: q })
      if (Math.hypot(q.x - serie.ultimo.x, q.y - serie.ultimo.y) < 4) return
      cambiar((d) => ({ ...d, muros: [...d.muros, muroNuevo(d, serie.ultimo, q)] }))
      const cierra = q.x === serie.inicio.x && q.y === serie.inicio.y
      setSerie(cierra ? null : { ...serie, ultimo: q })
      return
    }
    if (abriendo) {
      const nueva = aberturaEn(p)
      if (nueva) {
        cambiar((d) => ({ ...d, aberturas: [...d.aberturas, nueva] }))
        // Elegida, sus opciones quedan a la vista sin soltar la herramienta.
        setElegido(nueva.id)
      }
      return
    }
    e.currentTarget.setPointerCapture(e.pointerId)
    setEsquina(p)
  }

  function alSoltarLienzo(e: PointerEvent) {
    if (!esquina) return
    const p = punto(e)
    // Un clic sin arrastrar pone una escalera de tamaño común.
    const clic = Math.hypot(p.x - esquina.x, p.y - esquina.y) < 8 * px
    const r = rectangulo(esquina, clic ? { x: esquina.x + ESCALERA_INICIAL.ancho, y: esquina.y + ESCALERA_INICIAL.alto } : p)
    const id = siguienteId(dibujo)
    cambiar((d) => ({ ...d, escaleras: [...d.escaleras, { id, ...r, giro: r.ancho > r.alto ? 1 : 0 }] }))
    setEsquina(null)
    usar('elegir')
    setElegido(id)
  }

  /** Manejadores de una pieza que se arrastra; el clic sin mover solo la elige. */
  function agarre(id: number, aplicar: Arrastre['aplicar']) {
    return {
      onPointerDown: (e: PointerEvent<SVGElement>) => {
        if (e.button === 2) setElegido(id)
        if (e.button !== 0) return
        e.stopPropagation()
        e.currentTarget.setPointerCapture(e.pointerId)
        setElegido(id)
        arrastre.current = { desde: punto(e), base: dibujo, aplicar, movido: false }
      },
      onPointerMove: (e: PointerEvent<SVGElement>) => {
        const a = arrastre.current
        if (!a) return
        const p = punto(e)
        const delta = { x: p.x - a.desde.x, y: p.y - a.desde.y }
        if (!a.movido && Math.hypot(delta.x, delta.y) < 4 * px) return
        a.movido = true
        setVivo(a.aplicar(a.base, p, delta))
      },
      onPointerUp: () => {
        if (arrastre.current?.movido && vivo) cambiar(() => vivo)
        arrastre.current = null
        setVivo(null)
      },
      onPointerCancel: () => {
        arrastre.current = null
        setVivo(null)
      },
    }
  }

  /** Con la goma, un clic quita la pieza; con el puntero, se elige y se arrastra. */
  function zona(id: number, aplicar: Arrastre['aplicar']) {
    if (!borrando) return agarre(id, aplicar)
    return {
      className: 'cursor-pointer',
      onPointerEnter: () => setPorBorrar(id),
      onPointerLeave: () => setPorBorrar(null),
      onClick: () => {
        eliminar(id)
        setPorBorrar(null)
      },
    }
  }

  // Quitar un muro quita también sus puertas y ventanas: se marcan juntos.
  const muroPorBorrar = borrando ? visible.muros.find((m) => m.id === porBorrar) : undefined
  const aberturasPorBorrar = borrando ? visible.aberturas.filter((a) => a.id === porBorrar || a.muro === porBorrar) : []
  const escaleraPorBorrar = borrando ? visible.escaleras.find((s) => s.id === porBorrar) : undefined
  const muroElegido = visible.muros.find((m) => m.id === elegido)
  const aberturaElegida = visible.aberturas.find((a) => a.id === elegido)
  const escaleraElegida = visible.escaleras.find((s) => s.id === elegido)
  const enRectangulo = esquina && cursor ? rectangulo(esquina, cursor.p) : null

  return (
    <ViewportPortal>
      <svg
        width={1}
        height={1}
        className="absolute top-0 left-0 overflow-visible"
        style={{ zIndex: 5000 }}
        onContextMenu={(e) => e.preventDefault()}
      >
        <TrazosDibujo dibujo={visible} />

        <rect
          x={-LIENZO / 2}
          y={-LIENZO / 2}
          width={LIENZO}
          height={LIENZO}
          fill="transparent"
          style={{ pointerEvents: 'all', cursor: dibujandoPieza ? 'crosshair' : 'default' }}
          onPointerDown={alPresionar}
          onPointerMove={(e) => dibujandoPieza && setCursor({ p: punto(e), libre: e.shiftKey })}
          onPointerUp={alSoltarLienzo}
          onPointerLeave={() => setCursor(null)}
          onPointerCancel={() => setEsquina(null)}
          onDoubleClick={() => setSerie(null)}
        />

        {/* Zonas para elegir, arrastrar o borrar, más anchas que el trazo. `nopan`: arrastrarlas no mueve la vista. */}
        {!dibujandoPieza && (
          <g className="nopan" style={{ pointerEvents: 'all' }}>
            {visible.escaleras.map((s) => (
              <rect
                key={s.id}
                x={s.x}
                y={s.y}
                width={s.ancho}
                height={s.alto}
                fill="transparent"
                className="cursor-move"
                {...zona(s.id, (b, _, delta) => ({
                  ...b,
                  escaleras: b.escaleras.map((o) =>
                    o.id === s.id ? { ...o, x: Math.round((o.x + delta.x) / 5) * 5, y: Math.round((o.y + delta.y) / 5) * 5 } : o,
                  ),
                }))}
              />
            ))}
            {visible.muros.map((m) => (
              <line
                key={m.id}
                x1={m.x1}
                y1={m.y1}
                x2={m.x2}
                y2={m.y2}
                stroke="transparent"
                strokeWidth={Math.max(grosor(m) + 4, 16 * px)}
                className={m.y1 === m.y2 ? 'cursor-ns-resize' : m.x1 === m.x2 ? 'cursor-ew-resize' : 'cursor-move'}
                {...zona(m.id, (b, _, delta) => moverMuro(b, m.id, delta, ayudas))}
              />
            ))}
            {visible.aberturas.map((a) => {
              const m = muros.get(a.muro)
              if (!m) return null
              const [p, q] = [puntoEn(m, a.centro - a.ancho / 2), puntoEn(m, a.centro + a.ancho / 2)]
              return (
                <line
                  key={a.id}
                  x1={p.x}
                  y1={p.y}
                  x2={q.x}
                  y2={q.y}
                  stroke="transparent"
                  strokeWidth={Math.max(grosor(m) + 8, 20 * px)}
                  className="cursor-move"
                  {...zona(a.id, (b, donde) => {
                    const cerca = muroCercano(b.muros, donde, 40 * px)
                    const actual = b.aberturas.find((o) => o.id === a.id)
                    const nueva = cerca && actual && encajar(b, cerca.muro, { ...actual, centro: cerca.centro })
                    return nueva ? { ...b, aberturas: b.aberturas.map((o) => (o.id === a.id ? nueva : o)) } : (vivo ?? b)
                  })}
                />
              )
            })}
          </g>
        )}

        {/* Lo elegido, con sus puntos para estirar */}
        <g className="nopan">
          {muroElegido && (
            <>
              <line {...lineaDe(muroElegido)} className={MARCA} strokeWidth={grosor(muroElegido) + 4} strokeOpacity={0.45} pointerEvents="none" />
              {extremos(muroElegido).map((p, i) => (
                <circle
                  key={i}
                  cx={p.x}
                  cy={p.y}
                  r={7 * px}
                  strokeWidth={2 * px}
                  className={`cursor-move fill-background ${MARCA}`}
                  style={{ pointerEvents: 'all' }}
                  {...agarre(muroElegido.id, (b, donde) => {
                    const original = b.muros.find((m) => m.id === muroElegido.id)
                    return original ? moverPunta(b, extremos(original)[i], donde, ayudas) : b
                  })}
                />
              ))}
            </>
          )}
          {aberturaElegida && muros.get(aberturaElegida.muro) && (
            <g pointerEvents="none">
              <SimboloAbertura muro={muros.get(aberturaElegida.muro)!} abertura={aberturaElegida} className={MARCA} />
            </g>
          )}
          {escaleraElegida && (
            <>
              <g pointerEvents="none">
                <SimboloEscalera escalera={escaleraElegida} className={MARCA} />
              </g>
              {[0, 1, 2, 3].map((i) => {
                const s = escaleraElegida
                const p = { x: s.x + (i % 2) * s.ancho, y: s.y + (i > 1 ? s.alto : 0) }
                return (
                  <rect
                    key={i}
                    x={p.x - 6 * px}
                    y={p.y - 6 * px}
                    width={12 * px}
                    height={12 * px}
                    strokeWidth={2 * px}
                    className={`fill-background ${MARCA} ${i === 0 || i === 3 ? 'cursor-nwse-resize' : 'cursor-nesw-resize'}`}
                    style={{ pointerEvents: 'all' }}
                    {...agarre(s.id, (b, donde) => ({
                      ...b,
                      escaleras: b.escaleras.map((o) =>
                        // La esquina opuesta queda quieta.
                        o.id === s.id ? { ...o, ...rectangulo({ x: o.x + (i % 2 ? 0 : o.ancho), y: o.y + (i > 1 ? 0 : o.alto) }, donde) } : o,
                      ),
                    }))}
                  />
                )
              })}
            </>
          )}
        </g>

        {/* Lo que quitará la goma */}
        <g pointerEvents="none">
          {muroPorBorrar && <line {...lineaDe(muroPorBorrar)} className={MARCA_BORRAR} strokeWidth={grosor(muroPorBorrar) + 2} strokeLinecap="square" />}
          {aberturasPorBorrar.map((a) => {
            const m = muros.get(a.muro)
            return m && <SimboloAbertura key={a.id} muro={m} abertura={a} className={MARCA_BORRAR} />
          })}
          {escaleraPorBorrar && <SimboloEscalera escalera={escaleraPorBorrar} className={MARCA_BORRAR} />}
        </g>

        {/* Lo que se va a dibujar */}
        <g pointerEvents="none">
          {ajustado && serie && (
            <line
              x1={serie.ultimo.x}
              y1={serie.ultimo.y}
              x2={ajustado.x}
              y2={ajustado.y}
              className={MARCA}
              strokeOpacity={0.6}
              strokeLinecap="square"
              strokeWidth={herramienta === 'exterior' ? 10 : 6}
            />
          )}
          {ajustado && <circle cx={ajustado.x} cy={ajustado.y} r={5 * px} strokeWidth={2 * px} className={`fill-background ${MARCA}`} />}
          {fantasma && muros.get(fantasma.muro) && <SimboloAbertura muro={muros.get(fantasma.muro)!} abertura={fantasma} className={MARCA} />}
          {enRectangulo && <SimboloEscalera escalera={{ id: 0, ...enRectangulo, giro: enRectangulo.ancho > enRectangulo.alto ? 1 : 0 }} className={MARCA} />}
        </g>
      </svg>
    </ViewportPortal>
  )
}

const lineaDe = (m: Muro) => ({ x1: m.x1, y1: m.y1, x2: m.x2, y2: m.y2 })
