import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'

interface Props {
  id: string
  etiqueta: string
  /** "2026-12-18" */
  valor: string | null
  alCambiar: (valor: string | null) => void
  min?: string | null
  max?: string | null
}

/** Día con etiqueta, para los filtros por periodo. */
export function CampoFecha({ id, etiqueta, valor, alCambiar, min, max }: Props) {
  return (
    <div className="grid gap-2">
      <Label htmlFor={id}>{etiqueta}</Label>
      <Input id={id} type="date" value={valor ?? ''} min={min ?? undefined} max={max ?? undefined} onChange={(e) => alCambiar(e.target.value || null)} />
    </div>
  )
}
