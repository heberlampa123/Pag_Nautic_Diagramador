import type { ReactNode } from 'react'
import { PaginaSinAcceso } from '@/componentes/comunes/PaginasEstado'
import { useTienePermiso } from '../hooks/usePermisos'
import type { CodigoPermiso } from '../tipos'

/** Muestra el contenido solo si el usuario tiene alguno de los permisos. */
export function RutaConPermiso({ permiso, children }: { permiso?: CodigoPermiso | CodigoPermiso[]; children: ReactNode }) {
  const tienePermiso = useTienePermiso()
  return tienePermiso(permiso) ? children : <PaginaSinAcceso />
}
