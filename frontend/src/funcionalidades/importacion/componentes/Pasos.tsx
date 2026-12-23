import { Check } from 'lucide-react'
import { cn } from '@/lib/utils'

const PASOS = ['Plantilla y archivo', 'Revisión', 'Listo']

export function Pasos({ actual }: { actual: 0 | 1 | 2 }) {
  return (
    <ol className="mb-5 flex items-center gap-2 text-sm sm:gap-3">
      {PASOS.map((texto, i) => {
        const hecho = i < actual || actual === 2
        return (
          <li key={texto} aria-current={i === actual ? 'step' : undefined} className="flex items-center gap-2 sm:gap-3">
            {i > 0 && <span className={cn('h-px w-4 sm:w-10', i <= actual ? 'bg-primary' : 'bg-border')} aria-hidden />}
            <span
              className={cn(
                'flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
                hecho || i === actual ? 'border-primary bg-primary text-primary-foreground' : 'text-muted-foreground',
              )}
            >
              {hecho ? <Check className="size-3.5" aria-hidden /> : i + 1}
            </span>
            <span className={i === actual ? 'font-medium' : 'text-muted-foreground max-sm:sr-only'}>{texto}</span>
          </li>
        )
      })}
    </ol>
  )
}
