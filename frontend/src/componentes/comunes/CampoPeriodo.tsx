import { aEntradaLocal } from '@/lib/fechas'
import { cn } from '@/lib/utils'
import { CampoFecha } from './CampoFecha'

export interface Periodo {
  /** "2026-12-18" */
  desde: string | null
  hasta: string | null
}

export const ultimosDias = (n: number): Periodo => ({ desde: aEntradaLocal(new Date(Date.now() - (n - 1) * 86_400_000)).slice(0, 10), hasta: null })

const ATAJOS = [
  { dias: 1, texto: 'Hoy' },
  { dias: 7, texto: '7 días' },
  { dias: 30, texto: '30 días' },
]

/** Desde y hasta, con los periodos más usados a un clic. Presionar el elegido lo quita. */
export function CampoPeriodo({ valor, alCambiar }: { valor: Periodo; alCambiar: (valor: Periodo) => void }) {
  return (
    <div className="grid gap-2">
      <div className="grid grid-cols-2 gap-3">
        <CampoFecha id="desde" etiqueta="Desde" valor={valor.desde} max={valor.hasta} alCambiar={(desde) => alCambiar({ ...valor, desde })} />
        <CampoFecha id="hasta" etiqueta="Hasta" valor={valor.hasta} min={valor.desde} alCambiar={(hasta) => alCambiar({ ...valor, hasta })} />
      </div>
      <div className="flex gap-1.5" role="group" aria-label="Periodos rápidos">
        {ATAJOS.map(({ dias, texto }) => {
          const periodo = ultimosDias(dias)
          const elegido = valor.desde === periodo.desde && valor.hasta === null
          return (
            <button
              key={dias}
              type="button"
              aria-pressed={elegido}
              onClick={() => alCambiar(elegido ? { desde: null, hasta: null } : periodo)}
              className={cn(
                'h-6 cursor-pointer rounded-full border px-2.5 text-xs outline-none transition-colors focus-visible:ring-3 focus-visible:ring-ring/50',
                elegido ? 'border-primary bg-primary/10 font-medium text-primary' : 'bg-card text-muted-foreground hover:border-primary/60 hover:text-foreground',
              )}
            >
              {texto}
            </button>
          )
        })}
      </div>
    </div>
  )
}
