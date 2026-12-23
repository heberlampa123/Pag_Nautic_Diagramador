import { cn } from '@/lib/utils'
import { useTipos } from '../hooks'
import { ICONOS } from '../iconos'

interface Props {
  valor: string | null
  alCambiar: (codigo: string) => void
  error?: string
}

/** Cuadrícula con la biblioteca de íconos (RF-08). */
export function SelectorIcono({ valor, alCambiar, error }: Props) {
  const tipos = useTipos(null).data
  // Los puntos de red (rosetas) son de la próxima versión: su ícono se ofrece cuando exista el tipo.
  const disponibles = Object.entries(ICONOS).filter(([codigo]) => codigo !== 'punto_red' || tipos?.some((t) => t.icono === codigo))

  return (
    <div className="grid gap-2">
      <span id="icono-etiqueta" className="text-sm font-medium">
        Ícono{valor && ICONOS[valor] ? `: ${ICONOS[valor].nombre}` : ''}
      </span>
      <div role="radiogroup" aria-labelledby="icono-etiqueta" className="flex flex-wrap gap-2">
        {disponibles.map(([codigo, { nombre, icono: Icono }]) => (
          <button
            key={codigo}
            type="button"
            role="radio"
            aria-checked={valor === codigo}
            aria-label={nombre}
            title={nombre}
            onClick={() => alCambiar(codigo)}
            className={cn(
              'flex size-11 items-center justify-center rounded-lg border outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50',
              valor === codigo && 'border-primary bg-primary/10 text-primary',
            )}
          >
            <Icono className="size-6" aria-hidden />
          </button>
        ))}
      </div>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </div>
  )
}
