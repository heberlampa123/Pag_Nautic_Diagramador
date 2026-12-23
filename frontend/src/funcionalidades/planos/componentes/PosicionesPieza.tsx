import { useEffect } from 'react'
import { cn } from '@/lib/utils'
import { grosor, type Abertura, type Dibujo, type Escalera, type Muro } from '../dibujo'
import { SimboloAbertura, SimboloEscalera } from './DibujoPlano'

const GIROS = [0, 1, 2, 3]

/**
 * Las cuatro posiciones de una puerta o escalera, dibujadas: al pasar el cursor por una, el plano ya se ve así,
 * y con un clic queda. Un muro o una ventana no tienen.
 */
export function PosicionesPieza({
  id,
  dibujo,
  alProbar,
  alElegir,
}: {
  id: number
  dibujo: Dibujo
  /** Muestra el cambio sin guardarlo; `null` vuelve a lo que hay. */
  alProbar: (d: Dibujo | null) => void
  alElegir: (d: Dibujo) => void
}) {
  // Si se cierra con el cursor encima, el plano no se queda con la prueba.
  useEffect(() => () => alProbar(null), [alProbar])
  const puerta = dibujo.aberturas.find((a) => a.id === id && a.tipo === 'puerta')
  const muro = puerta && dibujo.muros.find((m) => m.id === puerta.muro)
  const escalera = dibujo.escaleras.find((e) => e.id === id)
  const pieza = puerta ?? escalera
  if (!pieza) return null
  const con = (giro: number): Dibujo => ({
    ...dibujo,
    aberturas: dibujo.aberturas.map((a) => (a.id === id ? { ...a, giro } : a)),
    escaleras: dibujo.escaleras.map((e) => (e.id === id ? { ...e, giro } : e)),
  })
  return (
    <div>
      <p className="mb-1.5 text-xs text-muted-foreground">{puerta ? '¿Hacia dónde abre?' : '¿Hacia dónde va?'}</p>
      <div className="grid grid-cols-4 gap-1" onPointerLeave={() => alProbar(null)}>
        {GIROS.map((giro) => (
          <button
            key={giro}
            type="button"
            aria-pressed={giro === pieza.giro}
            aria-label={`Posición ${giro + 1}`}
            onPointerEnter={() => alProbar(con(giro))}
            onClick={() => {
              alProbar(null)
              if (giro !== pieza.giro) alElegir(con(giro))
            }}
            className={cn(
              'aspect-square min-w-14 rounded-md border p-1 transition-colors hover:border-primary hover:bg-accent',
              giro === pieza.giro && 'border-primary bg-primary/10',
            )}
          >
            {muro && puerta && <MuestraPuerta muro={muro} abertura={{ ...puerta, giro }} />}
            {escalera && <MuestraEscalera escalera={{ ...escalera, giro }} />}
          </button>
        ))}
      </div>
    </div>
  )
}

/** La puerta con un trozo de su muro, en el mismo sentido que en el plano. */
function MuestraPuerta({ muro: m, abertura }: { muro: Muro; abertura: Abertura }) {
  const largo = Math.hypot(m.x2 - m.x1, m.y2 - m.y1) || 1
  const [ux, uy] = [(m.x2 - m.x1) / largo, (m.y2 - m.y1) / largo]
  const a = abertura.ancho
  const lado = a * 2.4
  const tramo = (desde: number, hasta: number) => `M${ux * desde} ${uy * desde}L${ux * hasta} ${uy * hasta}`
  return (
    <svg viewBox={`${-lado / 2} ${-lado / 2} ${lado} ${lado}`} className="size-full" aria-hidden>
      <path d={tramo(-lado / 2, -a / 2) + tramo(a / 2, lado / 2)} strokeWidth={grosor(m)} className="stroke-slate-700 dark:stroke-slate-300" />
      <SimboloAbertura muro={{ ...m, x1: -ux * a, y1: -uy * a, x2: ux * a, y2: uy * a }} abertura={{ ...abertura, centro: a }} />
    </svg>
  )
}

function MuestraEscalera({ escalera: e }: { escalera: Escalera }) {
  const lado = Math.max(e.ancho, e.alto) + 8
  return (
    <svg viewBox={`${-lado / 2} ${-lado / 2} ${lado} ${lado}`} className="size-full" aria-hidden>
      <SimboloEscalera escalera={{ ...e, x: -e.ancho / 2, y: -e.alto / 2 }} />
    </svg>
  )
}
