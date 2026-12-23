import type { LucideIcon } from 'lucide-react'
import { NavLink } from 'react-router-dom'

interface PestanaPagina {
  ruta: string
  texto: string
  icono: LucideIcon
  cuenta?: number
}

/** Las pantallas de un módulo, con el estilo de las pestañas de los detalles. */
export function PestanasPagina({ nombre, pestanas }: { nombre: string; pestanas: PestanaPagina[] }) {
  return (
    <nav aria-label={nombre} className="mb-4 flex gap-2 overflow-x-auto overflow-y-hidden border-b">
      {pestanas.map(({ ruta, texto, icono: Icono, cuenta }) => (
        <NavLink
          key={ruta}
          to={ruta}
          end
          className={({ isActive }) =>
            `flex items-center gap-1.5 border-b-2 px-2 py-2 text-sm whitespace-nowrap transition-colors ${
              isActive ? 'border-primary font-medium' : 'border-transparent text-muted-foreground hover:text-foreground'
            }`
          }
        >
          <Icono className="size-4" aria-hidden />
          {texto}
          {!!cuenta && <span className="rounded-full bg-amber-500/15 px-1.5 text-[11px] text-amber-700 tabular-nums dark:text-amber-300">{cuenta}</span>}
        </NavLink>
      ))}
    </nav>
  )
}
