import type { ReactNode } from 'react'
import type { LucideIcon } from 'lucide-react'

interface Props {
  titulo: string
  icono?: LucideIcon
  accion?: ReactNode
  children: ReactNode
}

export function TarjetaPanel({ titulo, icono: Icono, accion, children }: Props) {
  return (
    <section className="grid grid-cols-[minmax(0,1fr)] content-start gap-2 rounded-xl border bg-card p-3 shadow-xs">
      <div className="flex min-h-7 items-center gap-2">
        {Icono && <Icono className="size-4 shrink-0 text-muted-foreground" aria-hidden />}
        <h3 className="min-w-0 flex-1 text-sm font-semibold">{titulo}</h3>
        {accion}
      </div>
      <div className="text-sm">{children}</div>
    </section>
  )
}
