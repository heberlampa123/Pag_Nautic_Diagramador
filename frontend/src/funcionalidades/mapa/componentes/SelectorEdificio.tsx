import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/componentes/ui/select'
import type { EdificioLista } from '../tipos'

interface PropsFiltro {
  etiqueta: string
  marcador: string
  items: { value: string; label: string }[]
  valor: number | null
  alCambiar: (id: number) => void
}

function Filtro({ etiqueta, marcador, items, valor, alCambiar }: PropsFiltro) {
  return (
    <label className="flex items-center gap-2">
      <span className="text-xs text-muted-foreground">{etiqueta}</span>
      <Select items={items} value={valor ? String(valor) : null} onValueChange={(v) => v && alCambiar(Number(v))}>
        <SelectTrigger size="sm" className="w-64" aria-label={etiqueta}>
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
    </label>
  )
}

/** Dos filtros: primero la sede y luego sus edificios. Al cambiar de sede se abre su primer edificio. */
export function SelectorEdificio({
  edificios,
  edificioId,
  alElegir,
}: {
  edificios: EdificioLista[]
  edificioId: number | null
  alElegir: (edificioId: number) => void
}) {
  const elegido = edificios.find((e) => e.id === edificioId)
  const sedes = [...new Map(edificios.map((e) => [e.sede_id, e.sede]))]
  const deLaSede = edificios.filter((e) => e.sede_id === elegido?.sede_id)

  return (
    <>
      <Filtro
        etiqueta="Sede"
        marcador="Elija una sede"
        items={sedes.map(([id, nombre]) => ({ value: String(id), label: nombre }))}
        valor={elegido?.sede_id ?? null}
        alCambiar={(sedeId) => {
          const primero = edificios.find((e) => e.sede_id === sedeId)
          if (primero && sedeId !== elegido?.sede_id) alElegir(primero.id)
        }}
      />
      <Filtro
        etiqueta="Edificio"
        marcador="Elija un edificio"
        items={deLaSede.map((e) => ({ value: String(e.id), label: e.nombre }))}
        valor={elegido?.id ?? null}
        alCambiar={alElegir}
      />
    </>
  )
}
