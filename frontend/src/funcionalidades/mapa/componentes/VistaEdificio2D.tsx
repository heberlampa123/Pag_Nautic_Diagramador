import { forwardRef, useState } from 'react'
import { createPortal } from 'react-dom'
import type { Caja, PisoEscena, Punto3, Ventana } from '../escena'
import { usePaleta, type Paleta, type PropsVistaEdificio } from '../vista'

/** Vista de frente (alzado): sin profundidad, solo la fachada. La escena conserva el fondo para una vista 3D futura. */
const PROFUNDIDAD = { x: 0, y: 0 }
const MARGEN = { izquierda: 50, derecha: 50, arriba: 40, abajo: 34 }

/**
 * Edificio en SVG, solo con sus pisos (planta baja abajo). Proyecta las cajas de la escena;
 * no calcula geometría propia. El nombre de cada piso sale junto al cursor. El piso elegido crece un poco y se resalta; los sótanos quedan bajo tierra.
 */
export const VistaEdificio2D = forwardRef<SVGSVGElement, PropsVistaEdificio>(function VistaEdificio2D(
  { escena, nombre, seleccion, resaltado, alSeleccionar, alAbrir },
  ref,
) {
  const [cursor, setCursor] = useState<{ piso: PisoEscena; x: number; y: number } | null>(null)
  const encima = cursor?.piso.id ?? null
  const c = usePaleta()
  const e = escena.caja
  const estaMarcado = (id?: number) => id !== undefined && (id === seleccion || id === encima || id === resaltado)
  // Con el cursor en un piso, los demás bajan la luz de sus ventanas.
  const luz = (id?: number) => ({ opacity: encima !== null && !estaMarcado(id) ? 0.35 : 1, transition: 'opacity .2s ease' })
  const W = MARGEN.izquierda + e.ancho + MARGEN.derecha
  // base: altura en pantalla del nivel del suelo (z = 0); los sótanos quedan debajo.
  const base = MARGEN.arriba + e.z + e.alto
  const H = base - e.z + MARGEN.abajo

  const p = ({ x, y, z }: Punto3) => `${MARGEN.izquierda + x + y * PROFUNDIDAD.x},${base - z - y * PROFUNDIDAD.y}`
  const poligono = (...puntos: Punto3[]) => puntos.map(p).join(' ')
  const frente = (k: Caja) =>
    poligono({ ...k }, { ...k, x: k.x + k.ancho }, { ...k, x: k.x + k.ancho, z: k.z + k.alto }, { ...k, z: k.z + k.alto })
  // Techo y alero: solo su frente.
  const volumen = (k: Caja, fondo: string = c.techo) => (
    <polygon points={frente(k)} fill={fondo} stroke={c.borde} className="pointer-events-none" />
  )

  return (
    <>
      <svg
        ref={ref}
        viewBox={`0 0 ${W} ${H}`}
        className="h-full w-full select-none"
        preserveAspectRatio="xMidYMid meet"
        fontFamily="Segoe UI, system-ui, Arial, sans-serif"
        onClick={() => alSeleccionar(null)}
        role="img"
        aria-label={`Edificio ${nombre}`}
      >
        <text x={W / 2} y={22} textAnchor="middle" fontSize={14} fontWeight={700} fill={c.texto}>
          {nombre}
        </text>
        {/* El piso elegido se dibuja al final para que, al crecer, quede por encima de sus vecinos. */}
        {[...escena.pisos].sort((a, b) => Number(a.id === seleccion) - Number(b.id === seleccion)).map((piso) => {
          const k = piso.caja
          const activo = seleccion === piso.id
          const marcado = estaMarcado(piso.id)
          return (
            <g
              key={piso.id}
              className="cursor-pointer"
              // Elegido: crece un poco desde su centro, con sombra, sin moverse de lugar.
              style={{
                transform: activo ? 'scale(1.04)' : undefined,
                transformBox: 'fill-box',
                transformOrigin: 'center',
                transition: 'transform .2s ease',
                filter: activo ? 'drop-shadow(0 6px 10px rgb(0 0 0 / .25))' : undefined,
              }}
              // Solo con ratón: al tocar, el piso elegido ya se describe en el panel.
              onPointerMove={(ev) => ev.pointerType === 'mouse' && setCursor({ piso, x: ev.clientX, y: ev.clientY })}
              onPointerLeave={() => setCursor(null)}
              onClick={(ev) => {
                ev.stopPropagation()
                alSeleccionar(piso.id)
              }}
              onDoubleClick={() => alAbrir(piso.id)}
            >
              <polygon
                points={frente(k)}
                fill={marcado ? c.seleccion : c.frente}
                fillOpacity={marcado ? (activo ? 0.35 : 0.18) : 1}
                stroke={activo ? c.seleccion : c.borde}
                strokeWidth={activo ? 2.5 : 1}
              />
              {/* Losa: franja entre pisos. */}
              {piso.datos.nivel >= 0 && (
                <rect x={MARGEN.izquierda + k.x} y={base - k.z - k.alto} width={k.ancho} height={3} fill={c.losa} className="pointer-events-none" />
              )}
              <g style={luz(piso.id)}>
                {piso.ventanas.map((v, i) => (
                  <Vidrio key={i} c={c} v={v} x={MARGEN.izquierda + v.x} y={base - v.z - v.alto} />
                ))}
              </g>
            </g>
          )
        })}

        {/* Tierra delante de los sótanos: quedan enterrados. */}
        <rect
          x={MARGEN.izquierda - 40}
          y={base}
          width={W - MARGEN.izquierda + 40}
          height={H - base}
          fill={c.tierra}
          fillOpacity={0.45}
          className="pointer-events-none"
        />
        <line x1={MARGEN.izquierda - 40} y1={base} x2={W} y2={base} stroke={c.borde} strokeWidth={1.5} className="pointer-events-none" />
        {/* Entrada: puerta con su marco. */}
        {escena.puerta && (
          <g className="pointer-events-none" style={luz(escena.pisos.find((x) => !x.subterraneo)?.id)}>
            <rect
              x={MARGEN.izquierda + escena.puerta.x - 3}
              y={base - escena.puerta.z - escena.puerta.alto - 3}
              width={escena.puerta.ancho + 6}
              height={escena.puerta.alto + 3}
              fill={c.puerta}
            />
            <Vidrio
              c={c}
              v={{ ...escena.puerta, paneles: 2 }}
              x={MARGEN.izquierda + escena.puerta.x}
              y={base - escena.puerta.z - escena.puerta.alto}
            />
          </g>
        )}
        {escena.alero && volumen(escena.alero)}
        {volumen(escena.techo)}
        {/* La imagen exportada no tiene cursor: ahí los nombres van al costado. */}
        <g data-solo-exportar display="none">
          {escena.pisos.map((piso) => (
            <text
              key={piso.id}
              x={MARGEN.izquierda - 12}
              y={base - piso.caja.z - piso.caja.alto / 2 + 4}
              textAnchor="end"
              fontSize={13}
              fontWeight={600}
              fill={c.texto}
            >
              {piso.nombre}
            </text>
          ))}
        </g>
      </svg>
      {cursor && createPortal(<NombrePiso {...cursor} />, document.body)}
    </>
  )
})

/** Nombre del piso junto al cursor; lo demás está en el panel derecho. Cerca del borde pasa al otro lado. */
function NombrePiso({ piso, x, y }: { piso: PisoEscena; x: number; y: number }) {
  const alOtroLado = x > window.innerWidth - 220
  return (
    <div
      role="tooltip"
      className="pointer-events-none fixed z-50 rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground shadow-lg"
      style={{ left: x, top: y, transform: `translate(${alOtroLado ? 'calc(-100% - 16px)' : '16px'}, -50%)` }}
    >
      {piso.nombre}
    </div>
  )
}

/**
 * Ventanal de un solo color, con su contorno. El muro de vidrio central no se cierra arriba o abajo
 * donde continúa en el piso vecino, para verse como una sola columna.
 */
function Vidrio({ c, v, x, y }: { c: Paleta; v: Ventana; x: number; y: number }) {
  const { ancho: w, alto: h } = v
  return (
    <g className="pointer-events-none">
      <rect x={x} y={y} width={w} height={h} fill={c.vidrio} stroke={v.cortina ? 'none' : c.marco} strokeWidth={1.2} />
      {v.cortina && (
        <>
          <line x1={x} y1={y} x2={x} y2={y + h} stroke={c.marco} strokeWidth={1.2} />
          <line x1={x + w} y1={y} x2={x + w} y2={y + h} stroke={c.marco} strokeWidth={1.2} />
          {!v.cortina.arriba && <line x1={x} y1={y} x2={x + w} y2={y} stroke={c.marco} strokeWidth={1.2} />}
          {!v.cortina.abajo && <line x1={x} y1={y + h} x2={x + w} y2={y + h} stroke={c.marco} strokeWidth={1.2} />}
        </>
      )}
    </g>
  )
}
