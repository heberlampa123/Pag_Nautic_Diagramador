import type { ReactNode } from 'react'
import { Popover } from '@base-ui/react/popover'
import { ChevronDown, EthernetPort, LayoutGrid } from 'lucide-react'
import { Button } from '@/componentes/ui/button'

const FLOTANTE = 'bg-background/95 shadow-md'

/** Botones arriba a la izquierda del diagrama: cada uno dice lo que hace o lo que se está viendo. */
export function BotonesDiagrama({ children }: { children: ReactNode }) {
  return <div className="flex flex-wrap gap-2">{children}</div>
}

/** Botón que despliega una lista; cerrada no tapa el dibujo y se cierra al presionar afuera. */
export function BotonLista({
  texto,
  nombre,
  abierto,
  alCambiar,
  children,
}: {
  texto: ReactNode
  nombre: string
  abierto: boolean
  alCambiar: (v: boolean) => void
  children: ReactNode
}) {
  return (
    <Popover.Root open={abierto} onOpenChange={alCambiar}>
      <Popover.Trigger render={<Button size="sm" variant="outline" title={nombre} className={`group ${FLOTANTE}`} />}>
        {texto}
        <ChevronDown className="transition-transform group-data-popup-open:rotate-180" />
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Positioner side="bottom" align="start" sideOffset={6} className="z-50">
          <Popover.Popup aria-label={nombre} className="grid w-60 gap-3 rounded-lg border bg-popover p-3 text-sm text-popover-foreground shadow-lg outline-none">
            {children}
          </Popover.Popup>
        </Popover.Positioner>
      </Popover.Portal>
    </Popover.Root>
  )
}

export function BotonInterfaces({ activo, alCambiar }: { activo: boolean; alCambiar: (v: boolean) => void }) {
  return (
    <Button
      size="sm"
      variant={activo ? 'default' : 'outline'}
      className={activo ? 'shadow-md' : FLOTANTE}
      aria-pressed={activo}
      title="Mostrar el puerto en cada extremo de los enlaces"
      onClick={() => alCambiar(!activo)}
    >
      <EthernetPort /> Interfaces
    </Button>
  )
}

export function BotonOrdenar({ onClick }: { onClick: () => void }) {
  return (
    <Button size="sm" variant="outline" className={FLOTANTE} title="Acomodar los equipos automáticamente" onClick={onClick}>
      <LayoutGrid /> Ordenar
    </Button>
  )
}
