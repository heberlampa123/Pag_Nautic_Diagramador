import { cn } from '@/lib/utils'

const PUNTOS = {
  azul: 'bg-primary',
  verde: 'bg-emerald-500',
  violeta: 'bg-violet-500',
  ambar: 'bg-amber-500',
  rojo: 'bg-red-500',
  gris: 'bg-muted-foreground/50',
}

export type ColorIndicador = keyof typeof PUNTOS

interface Indicador {
  id: string
  texto: string
  valor: number | undefined
  color: ColorIndicador
}

interface Props {
  indicadores: Indicador[]
  /** Si se pueden elegir, filtran la lista de abajo. */
  elegido?: string
  alElegir?: (id: string) => void
}

export function Indicadores({ indicadores, elegido, alElegir }: Props) {
  return (
    <div className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
      {indicadores.map(({ id, texto, valor, color }) => {
        const contenido = (
          <>
            <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
              <span className={cn('size-2 rounded-full', PUNTOS[color])} aria-hidden /> {texto}
            </span>
            <span className="mt-1 block text-2xl font-semibold tabular-nums">{valor?.toLocaleString('es-BO') ?? '—'}</span>
          </>
        )
        const clase = 'rounded-xl border bg-card p-3 text-left shadow-xs'
        return alElegir ? (
          <button
            key={id}
            type="button"
            aria-pressed={id === elegido}
            onClick={() => alElegir(id)}
            className={cn(
              clase,
              'cursor-pointer outline-none transition-colors hover:border-primary/60 hover:bg-primary/5 focus-visible:ring-3 focus-visible:ring-ring/50',
              id === elegido && 'border-primary bg-primary/5 ring-1 ring-primary',
            )}
          >
            {contenido}
          </button>
        ) : (
          <div key={id} className={clase}>
            {contenido}
          </div>
        )
      })}
    </div>
  )
}
