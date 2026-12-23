import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useSesion } from '../hooks/useSesion'

function Cargando() {
  return (
    <div className="flex min-h-screen items-center justify-center text-muted-foreground" aria-busy>
      Cargando…
    </div>
  )
}

/** Solo con sesión iniciada; si debe cambiar la contraseña, lo lleva a esa pantalla (RN-20). */
export function RutaProtegida() {
  const { usuario, cargando } = useSesion()
  const ubicacion = useLocation()

  if (cargando) return <Cargando />
  if (!usuario) return <Navigate to="/iniciar-sesion" replace state={{ desde: ubicacion.pathname + ubicacion.search }} />
  if (usuario.debe_cambiar_password && ubicacion.pathname !== '/cambiar-password') {
    return <Navigate to="/cambiar-password" replace />
  }
  return <Outlet />
}

/** Solo sin sesión (pantalla de inicio de sesión). */
export function RutaInvitado() {
  const { usuario, cargando } = useSesion()
  const ubicacion = useLocation()

  if (cargando) return <Cargando />
  if (usuario) {
    const desde = (ubicacion.state as { desde?: string } | null)?.desde ?? '/'
    return <Navigate to={desde} replace />
  }
  return <Outlet />
}
