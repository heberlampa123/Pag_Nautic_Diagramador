import type { ComponentProps } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { conFicha, type PestanaEquipo } from '../ficha'

/** Enlace a un equipo: abre sus detalles sobre la pantalla en la que se está. */
export function EnlaceFicha({ id, pestana, ...props }: Omit<ComponentProps<typeof Link>, 'to' | 'id'> & { id: number; pestana?: PestanaEquipo }) {
  const { pathname, search } = useLocation()
  return <Link {...props} to={{ pathname, search: conFicha(search, id, pestana) }} />
}
