import { Building2, UserRound } from 'lucide-react'

/** Ícono y color de cada uno, iguales en la lista y en sus detalles. */
export const UNIDAD = { icono: Building2, tono: { icono: 'text-blue-600 dark:text-blue-300', fondo: 'bg-blue-50 dark:bg-blue-950' } }
export const CUSTODIO = { icono: UserRound, tono: { icono: 'text-teal-600 dark:text-teal-300', fondo: 'bg-teal-50 dark:bg-teal-950' } }

export const ESTADOS = [
  { value: 'todos', label: 'Todos' },
  { value: 'activos', label: 'Activos' },
  { value: 'inactivos', label: 'Inactivos' },
]
