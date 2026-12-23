import { BadgeCheck, Cable, Factory, FolderTree, Package, Shapes, Tags } from 'lucide-react'
import type { TonoFicha } from '@/componentes/comunes/Ficha'
import type { MedioCable } from './tipos'

/** Íconos de cada lista. Los tipos y modelos llevan además el ícono y el color del equipo (`iconoDeTipo`, `tonoDeTipo`). */
export const TIPO = Shapes
export const MODELO = Package
export const NOMENCLATURA = Tags
export const REVISION = BadgeCheck
export const MARCA = { icono: Factory, tono: { icono: 'text-indigo-600 dark:text-indigo-300', fondo: 'bg-indigo-50 dark:bg-indigo-950' } }
export const CATEGORIA = { icono: FolderTree, tono: { icono: 'text-teal-600 dark:text-teal-300', fondo: 'bg-teal-50 dark:bg-teal-950' } }

/** Los colores del cable en los diagramas. */
const TONO_MEDIO: Record<MedioCable, TonoFicha> = {
  cobre: { icono: 'text-blue-600 dark:text-blue-300', fondo: 'bg-blue-50 dark:bg-blue-950' },
  fibra: { icono: 'text-orange-600 dark:text-orange-300', fondo: 'bg-orange-50 dark:bg-orange-950' },
  consola: { icono: 'text-zinc-600 dark:text-zinc-300', fondo: 'bg-zinc-100 dark:bg-zinc-800' },
}
export const cable = (medio: MedioCable) => ({ icono: Cable, tono: TONO_MEDIO[medio] })
