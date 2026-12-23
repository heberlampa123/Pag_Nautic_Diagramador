import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { cn } from '@/lib/utils'
import type { EdificioInicio, Estados } from '../inicio'

/** El cielo acompaña la hora del usuario. Arriba siempre es oscuro: ahí va el saludo, en blanco. */
const CIELOS = {
  amanecer: 'from-indigo-900 via-indigo-500 to-amber-300',
  dia: 'from-blue-900 via-blue-600 to-sky-300',
  atardecer: 'from-indigo-950 via-purple-800 to-orange-400',
  noche: 'from-slate-950 via-indigo-950 to-blue-800',
}

function momento(hora: number): keyof typeof CIELOS {
  if (hora >= 5 && hora < 8) return 'amanecer'
  if (hora >= 8 && hora < 17) return 'dia'
  return hora >= 17 && hora < 19.5 ? 'atardecer' : 'noche'
}

/** Sol de 5:00 a 19:30 y luna el resto: cruzan el cielo de izquierda a derecha. */
function astro(hora: number) {
  const sol = hora >= 5 && hora < 19.5
  const avance = sol ? (hora - 5) / 14.5 : ((hora + 24 - 19.5) % 24) / 9.5
  return { sol, izquierda: 38 + avance * 54, arriba: 42 - Math.sin(avance * Math.PI) * 32 }
}

const ESTRELLAS = Array.from({ length: 46 }, (_, i) => ({ x: (i * 61.8) % 100, y: (i * 37.3) % 58, r: i % 5 === 0 ? 2 : 1 }))
  // Sin estrellas detrás del saludo.
  .filter((s) => s.x > 48 || s.y > 30)

const VENTANAS: { estado: keyof Estados; texto: string; clase: string }[] = [
  { estado: 'en_uso', texto: 'En uso', clase: 'bg-amber-200 shadow-[0_0_5px_rgb(253_230_138/0.75)]' },
  { estado: 'en_mantenimiento', texto: 'En mantenimiento', clase: 'bg-orange-500 shadow-[0_0_6px_rgb(249_115_22)]' },
  { estado: 'averiado', texto: 'Averiado', clase: 'bg-red-500 shadow-[0_0_7px_rgb(239_68_68)]' },
  { estado: 'en_almacen', texto: 'En almacén', clase: 'bg-violet-400' },
]

const FILAS = 3
const contar = (e: Estados) => VENTANAS.reduce((n, v) => n + (e[v.estado] ?? 0), 0)
const totalDe = (e: EdificioInicio) => e.pisos.reduce((n, p) => n + contar(p.estados), 0)

/** Una ventana encendida por equipo, repartidas por el piso como en un edificio de verdad. */
function Piso({ estados, columnas, retraso }: { estados: Estados; columnas: number; retraso: number }) {
  const espacios = columnas * FILAS
  const paso = [7, 11, 13, 1].find((n) => n === 1 || espacios % n !== 0)!
  const luces = new Map<number, string>()
  let n = 0
  for (const { estado, clase } of VENTANAS) {
    for (let i = 0; i < (estados[estado] ?? 0); i++) luces.set((n++ * paso) % espacios, clase)
  }
  return (
    <div className="grid gap-[3px] border-t border-white/10 px-1.5 py-[5px]" style={{ gridTemplateColumns: `repeat(${columnas}, 6px)` }}>
      {Array.from({ length: espacios }, (_, i) => {
        const luz = luces.get(i)
        return (
          <span
            key={i}
            className={cn('h-[5px] rounded-[1px]', luz ? `${luz} motion-safe:animate-[encender_500ms_ease-out_both]` : 'bg-white/[0.07]')}
            style={luz ? { animationDelay: `${retraso + ((i * 53) % 600)}ms` } : undefined}
          />
        )
      })}
    </div>
  )
}

function EdificioHorizonte({ edificio: e }: { edificio: EdificioInicio }) {
  const total = totalDe(e)
  const sobreTierra = e.pisos.filter((p) => p.nivel >= 0)
  const enSotano = e.pisos.filter((p) => p.nivel < 0).reduce((n, p) => n + contar(p.estados), 0)
  const columnas = Math.max(6, ...sobreTierra.map((p) => Math.ceil(contar(p.estados) / FILAS)))
  const averiados = e.pisos.reduce((n, p) => n + (p.estados.averiado ?? 0), 0)

  return (
    <Link
      to={`/topologia-fisica/${e.id}`}
      title={`Abrir ${e.nombre} en Topología física${enSotano ? ` · ${enSotano} en el sótano` : ''}`}
      className="group flex w-min min-w-20 flex-col items-center outline-none"
    >
      <span className="mb-1.5 rounded-full bg-slate-950/70 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-white tabular-nums transition group-hover:bg-white group-hover:text-slate-900 group-focus-visible:bg-white group-focus-visible:text-slate-900">
        {total} {total === 1 ? 'equipo' : 'equipos'}
      </span>
      {/* Antena: su luz es roja si hay algún equipo averiado. */}
      <span className="relative h-4 w-px bg-slate-900">
        <span
          className={cn(
            'absolute -top-0.5 -left-[2px] size-[5px] rounded-full',
            averiados ? 'bg-red-500 motion-safe:animate-pulse' : total ? 'bg-emerald-400' : 'bg-slate-500',
          )}
        />
      </span>
      <span className="h-1.5 w-2/5 rounded-t-sm bg-slate-800" />
      <span className="block rounded-t-[3px] bg-slate-900 shadow-lg ring-1 ring-white/10 transition duration-200 group-hover:-translate-y-1 group-hover:ring-2 group-hover:ring-white/70 group-focus-visible:ring-2 group-focus-visible:ring-white">
        {sobreTierra.toReversed().map((p, i) => (
          <Piso key={p.nivel} estados={p.estados} columnas={columnas} retraso={(sobreTierra.length - i) * 110} />
        ))}
      </span>
      {/* Suelo: todos los edificios se apoyan en la misma línea. */}
      <span className="flex h-11 w-full items-start justify-center px-1 pt-2">
        <span className="line-clamp-2 text-center text-[11px] leading-tight text-balance text-slate-300 group-hover:text-white">{e.nombre}</span>
      </span>
    </Link>
  )
}

/**
 * La universidad de un vistazo: cada edificio con sus pisos y una ventana encendida por equipo. Se presiona para
 * abrir su topología física.
 */
export function Horizonte({ edificios, ahora, children }: { edificios: EdificioInicio[] | undefined; ahora: Date; children: ReactNode }) {
  const hora = ahora.getHours() + ahora.getMinutes() / 60
  const { sol, izquierda, arriba } = astro(hora)
  const sedes = new Map<string, EdificioInicio[]>()
  for (const e of (edificios ?? []).toSorted((a, b) => totalDe(b) - totalDe(a))) sedes.set(e.sede, [...(sedes.get(e.sede) ?? []), e])

  return (
    <section className="relative isolate overflow-hidden rounded-2xl border bg-slate-950 text-white shadow-sm">
      <div className={cn('absolute inset-0 -z-10 bg-gradient-to-b', CIELOS[momento(hora)])} />
      <div className="absolute inset-0 -z-10 hidden bg-slate-950/45 dark:block" />
      {!sol && (
        <svg className="absolute inset-0 -z-10 size-full" aria-hidden>
          {ESTRELLAS.map((s, i) => (
            <circle
              key={i}
              cx={`${s.x}%`}
              cy={`${s.y}%`}
              r={s.r}
              fill="white"
              className="motion-safe:animate-[titilar_ease-in-out_infinite]"
              style={{ animationDuration: `${3 + (i % 4)}s`, animationDelay: `${-i * 0.4}s` }}
            />
          ))}
        </svg>
      )}
      <span
        aria-hidden
        className={cn('absolute -z-10 size-12 rounded-full', sol ? 'bg-amber-200 shadow-[0_0_60px_18px_rgb(253_230_138/0.45)]' : 'bg-slate-100 shadow-[0_0_40px_6px_rgb(226_232_240/0.3)]')}
        style={{ left: `${izquierda}%`, top: `${arriba}%` }}
      />

      <div className="p-6 pb-2 sm:px-8 sm:pt-7">{children}</div>

      {edificios && edificios.length > 0 && (
        <>
          <div className="overflow-x-auto [scrollbar-color:rgb(255_255_255/0.3)_transparent]">
            <div className="flex w-max min-w-full items-end">
              {[...sedes].map(([sede, lista]) => (
                <div key={sede} className="flex grow flex-col justify-end">
                  <div className="flex items-end justify-center gap-4 bg-[linear-gradient(to_top,var(--color-slate-950)_2.75rem,transparent_2.75rem)] px-4">
                    {lista.map((e) => (
                      <EdificioHorizonte key={e.id} edificio={e} />
                    ))}
                  </div>
                  <p className="border-l border-white/10 bg-slate-950 px-3 pt-1 pb-2 text-center text-[10px] font-medium tracking-wider whitespace-nowrap text-slate-500 uppercase">
                    {sede}
                  </p>
                </div>
              ))}
            </div>
          </div>
          <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-white/10 bg-slate-950 px-6 py-2.5 text-xs text-slate-400 sm:px-8">
            <span className="mr-auto">Cada ventana encendida es un equipo. Presione un edificio para ver su red.</span>
            {VENTANAS.map((v) => (
              <span key={v.estado} className="flex items-center gap-1.5">
                <span className={cn('h-[7px] w-2 rounded-[1px]', v.clase)} aria-hidden /> {v.texto}
              </span>
            ))}
          </div>
        </>
      )}
      {!edificios && <div className="h-72" />}
    </section>
  )
}
