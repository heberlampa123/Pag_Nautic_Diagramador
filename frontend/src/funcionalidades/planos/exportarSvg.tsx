import { createRoot } from 'react-dom/client'
import { flushSync } from 'react-dom'
import { iconoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { TrazosDibujo } from './componentes/DibujoPlano'
import { limites, type Dibujo, type Punto } from './dibujo'

export interface ContenidoSvg {
  titulo: string
  dibujo: Dibujo
  ambientes: (Punto & { nombre: string })[]
  equipos: (Punto & { nombre: string; icono: string })[]
}

const TINTA = '#334155'
/** El archivo se abre fuera del sistema: los colores van escritos en cada trazo y no en clases. Siempre en claro, para imprimir. */
const COLORES: Record<string, [atributo: string, valor: string][]> = {
  'stroke-slate-700': [['stroke', TINTA]],
  'fill-slate-700': [['fill', TINTA]],
  'fill-sky-200/60': [['fill', '#d9f0fd']],
  'fill-canvas/60': [['fill', '#ffffff']],
}

const recortar = (t: string, n: number) => (t.length > n ? `${t.slice(0, n - 1)}…` : t)

function Hoja({ titulo, dibujo, ambientes, equipos }: ContenidoSvg) {
  const l = limites(dibujo)
  const puntos = equipos.flatMap((e) => [e, { x: e.x + 64, y: e.y + 58 }])
  const x1 = Math.min(l.x, ...puntos.map((p) => p.x)) - 20
  const y1 = Math.min(l.y, ...puntos.map((p) => p.y)) - 50
  const x2 = Math.max(l.x + l.ancho, ...puntos.map((p) => p.x)) + 20
  const y2 = Math.max(l.y + l.alto, ...puntos.map((p) => p.y)) + 20
  return (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox={`${x1} ${y1} ${x2 - x1} ${y2 - y1}`} width={x2 - x1} height={y2 - y1} fontFamily="Arial, sans-serif">
      <title>{titulo}</title>
      <rect x={x1} y={y1} width={x2 - x1} height={y2 - y1} fill="#ffffff" />
      <text x={x1 + 20} y={y1 + 30} fontSize={18} fontWeight="bold" fill={TINTA}>
        {titulo}
      </text>
      <g id="plano">
        <TrazosDibujo dibujo={dibujo} />
      </g>
      <g id="equipos">
        {equipos.map((e, i) => {
          const Icono = iconoDeTipo(e.icono)
          return (
            <g key={i}>
              <rect x={e.x + 12} y={e.y} width={40} height={40} rx={10} fill="#ffffff" stroke="#94a3b8" />
              <Icono x={e.x + 20} y={e.y + 8} width={24} height={24} color={TINTA} />
              <text x={e.x + 32} y={e.y + 51} fontSize={9} textAnchor="middle" fill="#0f172a">
                {recortar(e.nombre, 14)}
              </text>
            </g>
          )
        })}
      </g>
      <g id="ambientes">
        {ambientes.map((a, i) => (
          <text key={i} x={a.x + 10} y={a.y + 20} fontSize={12} fontWeight="bold" fill="#0f172a">
            {a.nombre}
          </text>
        ))}
      </g>
    </svg>
  )
}

/** El plano como archivo SVG: líneas y textos, que se pueden ampliar sin perder nitidez o editar en otro programa. */
export function planoComoSvg(contenido: ContenidoSvg): Blob {
  const caja = document.createElement('div')
  const raiz = createRoot(caja)
  try {
    flushSync(() => raiz.render(<Hoja {...contenido} />))
    for (const e of caja.querySelectorAll('[class]')) {
      for (const clase of e.classList) COLORES[clase]?.forEach(([atributo, valor]) => e.setAttribute(atributo, valor))
      e.removeAttribute('class')
    }
    return new Blob(['<?xml version="1.0" encoding="UTF-8"?>\n', new XMLSerializer().serializeToString(caja.firstElementChild!)], { type: 'image/svg+xml' })
  } finally {
    raiz.unmount()
  }
}
