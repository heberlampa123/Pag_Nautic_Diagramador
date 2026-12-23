import { ChevronDown, ChevronRight, Keyboard, KeyRound, LogOut, Menu } from 'lucide-react'
import { useLocation, useNavigate } from 'react-router-dom'
import { SelectorTema } from '@/componentes/comunes/SelectorTema'
import { Button } from '@/componentes/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/componentes/ui/dropdown-menu'
import { BuscadorGlobal } from '@/funcionalidades/consultas/componentes/BuscadorGlobal'
import { describirAmbito, useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { useCerrarSesion, useSesion } from '@/funcionalidades/seguridad/hooks/useSesion'
import { MENU, OPCIONES_MENU } from './menu'

/** «Heber Lampa Torrez» → «HL». */
const iniciales = (nombre = '') =>
  nombre
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]!.toUpperCase())
    .join('')

export function Cabecera({ alAbrirMenu, alVerAtajos }: { alAbrirMenu: () => void; alVerAtajos: () => void }) {
  const { usuario } = useSesion()
  const tienePermiso = useTienePermiso()
  const cierre = useCerrarSesion()
  const navegar = useNavigate()
  const { pathname } = useLocation()
  // La opción del menú más específica que contiene la ruta actual (ej. /seguridad/roles → Usuarios y roles).
  const opcion = OPCIONES_MENU.filter((o) => (o.ruta === '/' ? pathname === '/' : pathname === o.ruta || pathname.startsWith(`${o.ruta}/`))).sort(
    (a, b) => b.ruta.length - a.ruta.length,
  )[0]
  const grupo = MENU.find((g) => opcion && g.opciones.includes(opcion))?.titulo

  return (
    <header className="sticky top-0 z-30 flex h-16 items-center gap-2 border-b bg-background/85 px-4 backdrop-blur-md lg:px-6">
      <Button variant="ghost" size="icon" className="lg:hidden" onClick={alAbrirMenu} aria-label="Abrir menú">
        <Menu />
      </Button>
      <div className="hidden min-w-0 md:block md:flex-1">
        {grupo && grupo !== 'General' && (
          <p className="flex items-center gap-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
            {grupo} <ChevronRight className="size-3" aria-hidden />
          </p>
        )}
        <h1 className="truncate text-[15px] leading-tight font-semibold">{opcion?.titulo ?? ''}</h1>
      </div>
      <div className="flex flex-1 justify-end md:flex-none">
        {tienePermiso(['consultas.ver', 'consultas.institucion']) && <BuscadorGlobal />}
      </div>

      <SelectorTema />
      <span className="mx-1 hidden h-6 w-px bg-border sm:block" aria-hidden />

      <DropdownMenu>
        <DropdownMenuTrigger render={<Button variant="ghost" className="h-10 gap-2 px-1.5" />}>
          <span className="flex size-8 items-center justify-center rounded-full bg-primary/12 text-xs font-semibold text-primary ring-1 ring-primary/20">
            {iniciales(usuario?.nombre)}
          </span>
          <span className="hidden text-left leading-tight sm:block">
            <span className="block max-w-40 truncate text-[13px] font-medium">{usuario?.nombre}</span>
            <span className="block max-w-40 truncate text-[11px] font-normal text-muted-foreground">{usuario?.roles[0]?.rol ?? 'Sin rol'}</span>
          </span>
          <ChevronDown className="size-4 text-muted-foreground" aria-hidden />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-64">
          <DropdownMenuGroup>
            <DropdownMenuLabel>
              <span className="block text-sm text-foreground">{usuario?.nombre}</span>
              <span className="block">{usuario?.usuario}</span>
            </DropdownMenuLabel>
          </DropdownMenuGroup>
          <DropdownMenuSeparator />
          <DropdownMenuGroup>
            <DropdownMenuLabel>Roles</DropdownMenuLabel>
            {usuario?.roles.length ? (
              usuario.roles.map((r) => (
                <p key={`${r.rol}-${r.ambito_tipo}-${r.ambito_id}`} className="px-1.5 py-0.5 text-sm">
                  {r.rol} <span className="text-muted-foreground">· {describirAmbito(r)}</span>
                </p>
              ))
            ) : (
              <p className="px-1.5 py-0.5 text-sm text-muted-foreground">Sin roles asignados</p>
            )}
          </DropdownMenuGroup>
          <DropdownMenuSeparator />
          <DropdownMenuItem onClick={alVerAtajos}>
            <Keyboard /> Atajos de teclado
          </DropdownMenuItem>
          <DropdownMenuItem onClick={() => navegar('/cambiar-password')}>
            <KeyRound /> Cambiar contraseña
          </DropdownMenuItem>
          <DropdownMenuItem variant="destructive" onClick={() => cierre.mutate()}>
            <LogOut /> Cerrar sesión
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </header>
  )
}
