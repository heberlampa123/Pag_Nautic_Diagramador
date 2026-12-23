import { Label } from '@/componentes/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/componentes/ui/select'

interface OpcionSeleccion {
  value: string
  label: string
}

interface Props {
  id: string
  etiqueta: string
  items: OpcionSeleccion[]
  valor: string | null
  alCambiar: (valor: string) => void
  error?: string
  deshabilitado?: boolean
  marcador?: string
}

export function CampoSeleccion({ id, etiqueta, items, valor, alCambiar, error, deshabilitado, marcador = 'Elija…' }: Props) {
  return (
    <div className="grid grid-cols-1 gap-2">
      <Label htmlFor={id}>{etiqueta}</Label>
      <Select items={items} value={valor} onValueChange={(v) => alCambiar(v as string)} disabled={deshabilitado}>
        <SelectTrigger id={id} className="w-full" aria-invalid={!!error}>
          <SelectValue placeholder={marcador} />
        </SelectTrigger>
        <SelectContent>
          {items.map((i) => (
            <SelectItem key={i.value} value={i.value}>
              {i.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </div>
  )
}
