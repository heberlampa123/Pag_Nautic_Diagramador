import type { ReactNode } from 'react'
import { LogoUtic } from '@/componentes/comunes/LogoUtic'
import { Marca } from '@/componentes/comunes/Marca'
import { SelectorTema } from '@/componentes/comunes/SelectorTema'
import ilustracion from '@/assets/ilustracion-red.webp'

/**
 * Nodos de la red de fondo, repartidos a mano para que no se vea como una grilla. Cada uno se une a sus dos vecinos
 * más cercanos: queda una malla irregular, como una red de campus vista de lejos.
 */
const NODOS: [number, number][] = [
  [300, 30], [270, 120], [390, 60], [520, 110], [580, 230], [470, 210], [90, 210], [20, 330], [130, 380],
  [560, 380], [480, 470], [590, 560], [30, 520], [140, 600], [260, 690], [400, 650], [520, 720], [80, 760], [330, 770],
  [590, 790], [230, 250], [370, 230],
]
const ENLACES = (() => {
  const vistos = new Set<string>()
  const enlaces: [number, number][] = []
  NODOS.forEach(([x, y], a) => {
    const cercanos = NODOS.map(([x2, y2], b) => ({ b, d: (x - x2) ** 2 + (y - y2) ** 2 }))
      .filter((n) => n.b !== a)
      .sort((m, n) => m.d - n.d)
      .slice(0, 2)
    for (const { b } of cercanos) {
      const clave = [a, b].sort((m, n) => m - n).join('-')
      if (vistos.has(clave)) continue
      vistos.add(clave)
      enlaces.push([a, b])
    }
  })
  return enlaces
})()

/** Red de fondo en todo el panel: líneas tenues, nodos que titilan y pulsos que viajan a distinto ritmo. */
function RedDeFondo() {
  return (
    <svg
      viewBox="0 0 600 800"
      preserveAspectRatio="xMidYMid slice"
      className="pointer-events-none absolute inset-0 size-full [mask-image:radial-gradient(ellipse_at_50%_42%,transparent_22%,black_60%)]"
      aria-hidden
    >
      {ENLACES.map(([a, b], i) => {
        const [x1, y1] = NODOS[a]
        const [x2, y2] = NODOS[b]
        return (
          <g key={i}>
            <line x1={x1} y1={y1} x2={x2} y2={y2} stroke="#93c5fd" strokeOpacity={0.14} strokeWidth={1} />
            {i % 2 === 0 && (
              <line
                x1={x1}
                y1={y1}
                x2={x2}
                y2={y2}
                pathLength={100}
                stroke="#67e8f9"
                strokeWidth={1.6}
                strokeLinecap="round"
                strokeDasharray="5 95"
                className="motion-safe:animate-[pulso_linear_infinite]"
                style={{ animationDuration: `${4 + (i % 5)}s`, animationDelay: `${-i * 0.7}s` }}
              />
            )}
          </g>
        )
      })}
      {NODOS.map(([x, y], i) => (
        <circle
          key={i}
          cx={x}
          cy={y}
          r={i % 3 === 0 ? 3 : 2}
          fill="#bae6fd"
          className="motion-safe:animate-[titilar_ease-in-out_infinite]"
          style={{ animationDuration: `${3 + (i % 4)}s`, animationDelay: `${-i * 0.45}s` }}
        />
      ))}
    </svg>
  )
}

/** Pantallas de acceso (ingreso y cambio de contraseña): marca a la izquierda y el formulario a la derecha. */
export function PantallaAcceso({ titulo, descripcion, children }: { titulo: string; descripcion: ReactNode; children: ReactNode }) {
  return (
    <main className="grid min-h-screen lg:grid-cols-[1.1fr_1fr]">
      <section className="relative hidden flex-col justify-between overflow-hidden bg-[radial-gradient(ellipse_at_top_left,#1e3a8a_0%,#0f172a_55%,#020617_100%)] p-10 text-white lg:flex">
        <RedDeFondo />
        <Marca className="relative" />
        <div className="relative grid justify-items-center gap-8">
          {/* El negro de la imagen desaparece con mix-blend-screen; flota despacio sobre la red. */}
          <img
            src={ilustracion}
            alt=""
            width={960}
            height={640}
            className="w-full max-w-lg mix-blend-screen [mask-image:radial-gradient(closest-side,black_60%,transparent)] motion-safe:animate-[flotar_7s_ease-in-out_infinite]"
          />
          <div className="max-w-md text-center">
            <h2 className="text-2xl font-semibold tracking-tight">Su red, a la vista</h2>
            <p className="mt-2 text-sm text-blue-100/70">
              Inventario de equipos, cableado por puertos, topología física y lógica y direccionamiento IP de la UTIC en un solo lugar.
            </p>
          </div>
        </div>
        <div className="relative flex items-center gap-3 text-xs text-blue-100/60">
          <LogoUtic fondo="oscuro" className="h-9" />
          <span className="border-l border-white/15 pl-3">Universidad Pública de El Alto</span>
        </div>
      </section>

      <section className="relative flex items-center justify-center bg-background p-6">
        <SelectorTema className="absolute top-4 right-4" />
        <div className="w-full max-w-sm">
          <Marca fondo="tema" className="mb-8 lg:hidden" />
          <h1 className="text-2xl font-semibold tracking-tight">{titulo}</h1>
          <p className="mt-1 mb-6 text-sm text-muted-foreground">{descripcion}</p>
          {children}
          <LogoUtic fondo="tema" className="mx-auto mt-10 h-9 opacity-90" />
        </div>
      </section>
    </main>
  )
}
