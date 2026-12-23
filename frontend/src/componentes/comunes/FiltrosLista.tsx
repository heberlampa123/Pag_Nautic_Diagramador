import type { ReactNode } from 'react'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'

interface Props {
  buscar: string
  alBuscar: (texto: string) => void
  marcador: string
  hayFiltros: boolean
  alLimpiar: () => void
  children?: ReactNode
}

/** Buscador, filtros y «Limpiar filtros» de una lista. */
export function FiltrosLista({ buscar, alBuscar, marcador, hayFiltros, alLimpiar, children }: Props) {
  return (
    <>
      <div className="mb-3 grid gap-3 sm:grid-flow-col sm:auto-cols-[minmax(10rem,14rem)] sm:grid-cols-[1fr]">
        <div className="grid gap-2">
          <Label htmlFor="buscar">Buscar</Label>
          <Input id="buscar" placeholder={marcador} value={buscar} onChange={(e) => alBuscar(e.target.value)} />
        </div>
        {children}
      </div>
      {hayFiltros && (
        <div className="mb-3 flex justify-end">
          <Button variant="outline" size="sm" onClick={alLimpiar}>
            Limpiar filtros
          </Button>
        </div>
      )}
    </>
  )
}
