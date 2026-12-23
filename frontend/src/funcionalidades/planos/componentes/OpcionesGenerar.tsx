import { AlignHorizontalDistributeCenter, MapPin } from 'lucide-react'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { cn } from '@/lib/utils'

const FORMAS = [
  {
    acomodar: true,
    titulo: 'Acomodar los ambientes',
    detalle: 'Los pone a los lados de un pasillo, con sus equipos dentro.',
    Icono: AlignHorizontalDistributeCenter,
  },
  { acomodar: false, titulo: 'Respetar su lugar', detalle: 'Los muros siguen los ambientes donde están ahora.', Icono: MapPin },
]

export interface OpcionesPlano {
  acomodar: boolean
  escalera: boolean
}

/** Lo que se elige al generar el plano de un piso o de todo el edificio. */
export function OpcionesGenerar({ valor, alCambiar, aviso }: { valor: OpcionesPlano; alCambiar: (v: OpcionesPlano) => void; aviso?: string }) {
  return (
    <>
      <div className="grid grid-cols-2 gap-2">
        {FORMAS.map((f) => (
          <button
            key={f.titulo}
            type="button"
            aria-pressed={valor.acomodar === f.acomodar}
            onClick={() => alCambiar({ ...valor, acomodar: f.acomodar })}
            className={cn(
              'grid content-start gap-1 rounded-lg border p-3 text-left text-sm transition-colors',
              valor.acomodar === f.acomodar ? 'border-primary bg-primary/10' : 'hover:bg-muted',
            )}
          >
            <span className="flex items-center gap-2 font-medium">
              <f.Icono className="size-4 shrink-0" /> {f.titulo}
            </span>
            <span className="text-xs text-muted-foreground">{f.detalle}</span>
          </button>
        ))}
      </div>
      {valor.acomodar && (
        <p className="text-xs text-muted-foreground">
          {aviso} Los cables doblados a mano habrá que volver a acomodarlos.
        </p>
      )}
      <Label className="flex items-center gap-2 font-normal">
        <Checkbox checked={valor.escalera} onCheckedChange={(v) => alCambiar({ ...valor, escalera: !!v })} /> Con escalera
      </Label>
    </>
  )
}
