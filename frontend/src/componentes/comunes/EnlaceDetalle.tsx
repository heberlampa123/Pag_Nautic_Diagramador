import type { ComponentProps } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { conDetalle, type Clase } from '@/hooks/useDetalle'

export function EnlaceDetalle({ clase, id, ...props }: Omit<ComponentProps<typeof Link>, 'to' | 'id'> & { clase: Clase; id: number }) {
  const { pathname, search } = useLocation()
  return <Link {...props} to={{ pathname, search: conDetalle(search, clase, id) }} />
}
