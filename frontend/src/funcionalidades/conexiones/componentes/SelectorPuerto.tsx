import { Label } from '@/componentes/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/componentes/ui/select'
import { CARAS, type Cara, type PuertoDisponible } from '../tipos'

interface Props {
  id: string
  etiqueta: string
  puertos: PuertoDisponible[] | undefined
  cargando: boolean
  puerto: number | null
  cara: Cara | null
  alCambiar: (puerto: number | null, cara: Cara | null) => void
  error?: string
}

/** Puerto y, en pasivos, cara. Los que no sirven se ven con su motivo pero no se eligen (RN-44). */
export function SelectorPuerto({ id, etiqueta, puertos, cargando, puerto, cara, alCambiar, error }: Props) {
  const elegido = puertos?.find((p) => p.id === puerto)
  const items = (puertos ?? []).map((p) => ({ value: String(p.id), label: p.motivo ? `${p.nombre} · ${p.motivo}` : p.nombre }))
  const libres = (puertos ?? []).filter((p) => p.disponible).length

  return (
    <div className="grid gap-2">
      <Label htmlFor={id}>{etiqueta}</Label>
      <div className="flex gap-2">
        <Select
          items={items}
          value={puerto ? String(puerto) : null}
          onValueChange={(v) => {
            const p = puertos?.find((x) => x.id === Number(v))
            alCambiar(p?.id ?? null, p?.cara_propuesta ?? null)
          }}
          disabled={cargando || !puertos}
        >
          <SelectTrigger id={id} className="w-full" aria-invalid={!!error}>
            <SelectValue placeholder={cargando ? 'Cargando…' : puertos ? `${libres} libres` : 'Elija el equipo'} />
          </SelectTrigger>
          <SelectContent>
            {(puertos ?? []).map((p) => (
              <SelectItem key={p.id} value={String(p.id)} disabled={!p.disponible}>
                {p.motivo ? `${p.nombre} · ${p.motivo}` : p.nombre}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {elegido?.tiene_caras && (
          <Select
            items={elegido.caras_libres.map((c) => ({ value: c, label: CARAS[c] }))}
            value={cara}
            onValueChange={(v) => alCambiar(elegido.id, v as Cara)}
          >
            <SelectTrigger className="w-36" aria-label="Cara">
              <SelectValue placeholder="Cara" />
            </SelectTrigger>
            <SelectContent>
              {elegido.caras_libres.map((c) => (
                <SelectItem key={c} value={c}>
                  {CARAS[c]}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
      </div>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </div>
  )
}
