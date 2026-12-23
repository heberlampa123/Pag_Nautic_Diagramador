import { PanelLeftClose, PanelLeftOpen } from 'lucide-react'
import { NavLink } from 'react-router-dom'
import { LogoUtic } from '@/componentes/comunes/LogoUtic'
import { Marca } from '@/componentes/comunes/Marca'
import { cn } from '@/lib/utils'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { MENU } from './menu'

/**
 * Menú de navegación filtrado por los permisos del usuario. Contraído queda como una franja de íconos
 * (con su nombre al pasar el mouse), para dar más espacio a los diagramas.
 */
export function BarraLateral({
  alNavegar,
  contraido = false,
  alAlternar,
}: {
  alNavegar?: () => void
  contraido?: boolean
  alAlternar?: () => void
}) {
  const tienePermiso = useTienePermiso()
  const grupos = MENU.map((g) => ({ ...g, opciones: g.opciones.filter((o) => tienePermiso(o.permiso)) })).filter(
    (g) => g.opciones.length > 0,
  )

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div className={cn('flex h-16 items-center border-b border-sidebar-border text-sidebar-accent-foreground', contraido ? 'justify-center px-0' : 'px-4')}>
        <Marca contraida={contraido} />
      </div>
      <nav aria-label="Menú principal" className={cn('flex-1 overflow-x-hidden overflow-y-auto py-3', contraido ? 'px-2' : 'px-3')}>
        {grupos.map((grupo, i) => (
          <div key={grupo.titulo} className="mb-4">
            {contraido ? (
              i > 0 && <hr className="mx-1 mb-3 border-sidebar-border" />
            ) : (
              <p className="px-2 pb-1.5 text-[10px] font-semibold tracking-[.14em] uppercase opacity-50">{grupo.titulo}</p>
            )}
            <ul className="grid gap-0.5">
              {grupo.opciones.map(({ titulo, ruta, icono: Icono }) => (
                <li key={ruta}>
                  <NavLink
                    to={ruta}
                    end={ruta === '/'}
                    onClick={alNavegar}
                    title={contraido ? titulo : undefined}
                    aria-label={contraido ? titulo : undefined}
                    className={({ isActive }) =>
                      cn(
                        'group relative flex items-center gap-2.5 rounded-lg py-2 text-[13px] transition-colors',
                        contraido ? 'justify-center px-0' : 'px-2.5',
                        isActive
                          ? 'bg-sidebar-accent font-medium text-sidebar-accent-foreground'
                          : 'hover:bg-sidebar-accent/60 hover:text-sidebar-accent-foreground',
                      )
                    }
                  >
                    {({ isActive }) => (
                      <>
                        {isActive && <span className="absolute inset-y-1.5 -left-3 w-1 rounded-r-full bg-sidebar-primary shadow-[0_0_8px] shadow-sidebar-primary/60" />}
                        <Icono className={cn('size-4 shrink-0', isActive ? 'text-sidebar-primary' : 'opacity-70 group-hover:opacity-100')} aria-hidden />
                        {!contraido && titulo}
                      </>
                    )}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>
      {!contraido && (
        <div className="flex items-center gap-2.5 px-5 pb-3 text-[11px] leading-tight opacity-70">
          <LogoUtic fondo="oscuro" className="h-7" />
          <span>Universidad Pública de El Alto</span>
        </div>
      )}
      {alAlternar && (
        <button
          type="button"
          onClick={alAlternar}
          title={contraido ? 'Expandir menú (Ctrl+B)' : 'Contraer menú (Ctrl+B)'}
          aria-label={contraido ? 'Expandir menú' : 'Contraer menú'}
          aria-expanded={!contraido}
          className={cn(
            'flex h-11 items-center gap-2 border-t border-sidebar-border text-[13px] transition-colors hover:bg-sidebar-accent/60 hover:text-sidebar-accent-foreground',
            contraido ? 'justify-center' : 'px-5',
          )}
        >
          {contraido ? <PanelLeftOpen className="size-4" aria-hidden /> : <PanelLeftClose className="size-4" aria-hidden />}
          {!contraido && (
            <>
              Contraer menú <kbd className="ml-auto rounded border border-sidebar-border px-1 font-mono text-[10px] opacity-60">Ctrl B</kbd>
            </>
          )}
        </button>
      )}
    </div>
  )
}
