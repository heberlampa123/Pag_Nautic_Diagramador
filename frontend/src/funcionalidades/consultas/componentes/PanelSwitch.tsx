import { Link } from 'react-router-dom'
import { cn } from '@/lib/utils'
import type { ResumenInicio } from '../inicio'

const PUERTOS = 48

const LEDS = {
  verde: 'bg-emerald-400 shadow-[0_0_8px_rgb(52_211_153)]',
  violeta: 'bg-violet-400 shadow-[0_0_8px_rgb(167_139_250)]',
  naranja: 'bg-orange-500 shadow-[0_0_8px_rgb(249_115_22)]',
  rojo: 'bg-red-500 shadow-[0_0_8px_rgb(239_68_68)]',
  apagado: 'bg-slate-600',
}

function Lectura({ texto, valor, led, a }: { texto: string; valor: number | undefined; led: keyof typeof LEDS; a: string }) {
  return (
    <Link
      to={a}
      className="group rounded-lg border border-white/10 bg-black/30 px-3.5 py-2.5 outline-none transition hover:border-white/30 hover:bg-black/50 focus-visible:ring-3 focus-visible:ring-ring/60"
    >
      <span className="flex items-center gap-2 text-xs whitespace-nowrap text-slate-400 group-hover:text-slate-200">
        <span className={cn('size-2 rounded-full', LEDS[valor ? led : 'apagado'], led === 'rojo' && valor && 'motion-safe:animate-pulse')} aria-hidden />
        {texto}
      </span>
      <span className="mt-1 block text-3xl font-semibold tracking-tight text-white tabular-nums">{valor ?? '–'}</span>
    </Link>
  )
}

/** Indicadores en el frente de un switch: sus 48 puertos muestran qué parte de los puertos de la red está en uso. */
export function PanelSwitch({ resumen }: { resumen: ResumenInicio | undefined }) {
  const { total = 0, ocupados = 0 } = resumen?.puertos ?? {}
  const uso = total ? ocupados / total : 0
  // Con algo en uso se enciende al menos uno.
  const encendidos = ocupados ? Math.max(1, Math.round(uso * PUERTOS)) : 0
  const estados = resumen?.equipos.estados
  const de = (n: number | undefined) => (resumen ? (n ?? 0) : undefined)

  return (
    <section
      aria-label="Indicadores de la red"
      className="relative rounded-xl border border-slate-700 bg-gradient-to-b from-slate-700 to-slate-900 px-7 py-4 text-white shadow-md dark:from-slate-800 dark:to-slate-950"
    >
      {['top-3 left-2', 'bottom-3 left-2', 'top-3 right-2', 'bottom-3 right-2'].map((p) => (
        <span key={p} className={cn('absolute size-2.5 rounded-full bg-slate-400/70 ring-1 ring-black/40', p)} aria-hidden />
      ))}
      <div className="grid items-center gap-5 xl:grid-cols-[26.5rem_minmax(0,1fr)]">
        <div className="min-w-0">
          <p className="mb-2 flex max-w-[26.5rem] items-baseline justify-between gap-6 text-xs text-slate-300">
            <span>
              <b className="text-sm font-semibold text-white tabular-nums">{ocupados.toLocaleString('es-BO')}</b> de {total.toLocaleString('es-BO')} puertos
              conectados
            </span>
            <span className="text-emerald-300 tabular-nums">{Math.round(uso * 100)} %</span>
          </p>
          <div className="grid max-w-[26.5rem] auto-cols-fr grid-flow-col grid-rows-2 gap-x-0.5 gap-y-1.5 sm:gap-x-1" aria-hidden>
            {Array.from({ length: PUERTOS }, (_, i) => (
              <span
                key={i}
                className={cn('relative h-4 min-w-0 rounded-[2px] border border-black/60 bg-slate-950', i % 2 ? 'rounded-b-[4px]' : 'rounded-t-[4px]', i % 12 < 2 && i >= 2 && 'sm:ml-1')}
              >
                <span
                  className={cn(
                    'absolute left-1/2 size-[5px] -translate-x-1/2 rounded-full',
                    i % 2 ? 'bottom-[3px]' : 'top-[3px]',
                    i < encendidos ? 'bg-emerald-400 shadow-[0_0_5px_rgb(52_211_153)] motion-safe:animate-[parpadeo_steps(1)_infinite]' : 'bg-slate-700',
                  )}
                  style={i < encendidos ? { animationDuration: `${1.6 + ((i * 7) % 9) / 4}s`, animationDelay: `${-((i * 13) % 17) / 5}s` } : undefined}
                />
              </span>
            ))}
          </div>
        </div>
        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          <Lectura texto="En uso" valor={de(estados?.en_uso)} led="verde" a="/dispositivos?estado=en_uso" />
          <Lectura texto="Por ubicar" valor={de(resumen?.equipos.por_ubicar)} led="violeta" a="/dispositivos?por_ubicar=1" />
          <Lectura texto="Mantenimiento" valor={de(estados?.en_mantenimiento)} led="naranja" a="/dispositivos?estado=en_mantenimiento" />
          <Lectura texto="Averiados" valor={de(estados?.averiado)} led="rojo" a="/dispositivos?estado=averiado" />
        </div>
      </div>
    </section>
  )
}
