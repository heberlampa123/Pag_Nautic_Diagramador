import { useId, useState } from 'react'
import { Combobox } from '@base-ui/react/combobox'
import { CheckIcon, ChevronDownIcon, XIcon } from 'lucide-react'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { useCustodios } from '@/funcionalidades/organizacion/hooks'
import { useDiferido } from '@/hooks/useDiferido'

interface Opcion {
  id: number
  nombre: string
  detalle?: string
}

interface Props {
  custodioId: number | null
  alCambiar: (custodioId: number | null) => void
  error?: string
  /** Solo custodios de las unidades que ocupan ese edificio. */
  edificioId?: number
  /** El que tiene hoy: se muestra aunque no esté entre los encontrados. */
  actual?: { id: number; nombre_completo: string } | null
}

/** Custodios activos en un solo campo: al escribir el nombre o cargo se despliegan las coincidencias. */
export function SelectorCustodio({ custodioId, alCambiar, error, edificioId, actual }: Props) {
  const id = useId()
  const [buscar, setBuscar] = useState('')
  const [elegido, setElegido] = useState<Opcion | null>(actual ? { id: actual.id, nombre: actual.nombre_completo } : null)
  const buscarDiferido = useDiferido(buscar)
  const { data, isError } = useCustodios({ buscar: buscarDiferido, unidad_id: null, edificio_id: edificioId, estado: 'activos', page: 1, por_pagina: 100 })
  const opciones: Opcion[] = (data?.data ?? []).map((c) => ({
    id: c.id,
    nombre: c.nombre_completo,
    detalle: [c.cargo, c.unidad.nombre].filter(Boolean).join(' · '),
  }))
  const vacio = isError
    ? 'No se pudo cargar la lista de custodios.'
    : !data || buscar !== buscarDiferido
      ? 'Buscando…'
      : `Ningún custodio${edificioId ? ' de este edificio' : ''} coincide.`

  return (
    <div className="grid gap-2 sm:col-span-2">
      <Label htmlFor={id}>Custodio (opcional)</Label>
      <Combobox.Root
        items={opciones}
        // El servidor ya filtra, también por cargo.
        filter={null}
        value={elegido?.id === custodioId ? elegido : null}
        onValueChange={(o) => {
          setElegido(o)
          alCambiar(o?.id ?? null)
        }}
        // Al elegir, el campo toma el nombre: eso no es una búsqueda.
        onInputValueChange={(texto, { reason }) => setBuscar(reason === 'input-change' ? texto : '')}
        itemToStringLabel={(o) => o.nombre}
        isItemEqualToValue={(a, b) => a.id === b.id}
        autoHighlight
      >
        <Combobox.InputGroup className="relative">
          <Combobox.Input
            id={id}
            render={<Input className="pr-14" />}
            placeholder="Sin custodio: escriba un nombre o cargo"
            aria-invalid={!!error}
            aria-describedby={error ? `${id}-error` : undefined}
          />
          <div className="absolute inset-y-0 right-2 flex items-center gap-1 text-muted-foreground">
            <Combobox.Clear aria-label="Dejar sin custodio" className="rounded hover:text-foreground">
              <XIcon className="size-4" />
            </Combobox.Clear>
            <Combobox.Trigger aria-label="Ver custodios" className="rounded hover:text-foreground">
              <ChevronDownIcon className="size-4" />
            </Combobox.Trigger>
          </div>
        </Combobox.InputGroup>
        <Combobox.Portal>
          <Combobox.Positioner sideOffset={4} className="isolate z-50">
            <Combobox.Popup className="max-h-[min(18rem,var(--available-height))] w-(--anchor-width) overflow-y-auto rounded-lg bg-popover p-1 text-sm text-popover-foreground shadow-md ring-1 ring-foreground/10">
              <Combobox.Empty>
                <p className="px-2 py-1.5 text-muted-foreground">{vacio}</p>
              </Combobox.Empty>
              <Combobox.List>
                {(o: Opcion) => (
                  <Combobox.Item
                    key={o.id}
                    value={o}
                    className="flex cursor-default items-center gap-2 rounded-md px-2 py-1.5 outline-hidden select-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                  >
                    <span className="grid min-w-0 flex-1">
                      <span className="truncate">{o.nombre}</span>
                      <span className="truncate text-xs text-muted-foreground">{o.detalle}</span>
                    </span>
                    <Combobox.ItemIndicator>
                      <CheckIcon className="size-4" />
                    </Combobox.ItemIndicator>
                  </Combobox.Item>
                )}
              </Combobox.List>
            </Combobox.Popup>
          </Combobox.Positioner>
        </Combobox.Portal>
      </Combobox.Root>
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  )
}
