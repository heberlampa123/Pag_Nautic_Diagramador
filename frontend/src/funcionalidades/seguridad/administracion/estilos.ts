import { KeyRound, ShieldCheck, UserRound } from 'lucide-react'
import type { TonoPildora } from '@/componentes/comunes/Pildora'
import type { EstadoPermisoExcepcional, Permiso } from './tipos'

/** Ícono y color de cada uno, iguales en la lista y en sus detalles. */
export const USUARIO = { icono: UserRound, tono: { icono: 'text-blue-600 dark:text-blue-300', fondo: 'bg-blue-50 dark:bg-blue-950' } }
export const ROL = { icono: ShieldCheck, tono: { icono: 'text-violet-600 dark:text-violet-300', fondo: 'bg-violet-50 dark:bg-violet-950' } }
export const EXCEPCIONAL = { icono: KeyRound, tono: { icono: 'text-amber-600 dark:text-amber-300', fondo: 'bg-amber-50 dark:bg-amber-950' } }

export const ESTADOS_PERMISO: Record<EstadoPermisoExcepcional, { texto: string; tono: TonoPildora }> = {
  vigente: { texto: 'Vigente', tono: 'verde' },
  programado: { texto: 'Programado', tono: 'violeta' },
  vencido: { texto: 'Vencido', tono: 'gris' },
  revocado: { texto: 'Revocado', tono: 'rojo' },
}

/** Conserva siempre todos los permisos. */
export const ROL_ADMINISTRADOR = 'Administrador del sistema'

const NOMBRES_MODULO: Record<string, string> = {
  Seguridad: 'Seguridad',
  Catalogo: 'Catálogos',
  Organizacion: 'Organización',
  Infraestructura: 'Infraestructura',
  Dispositivos: 'Dispositivos',
  Importacion: 'Importación',
  TopologiaFisica: 'Topología física',
  TopologiaLogica: 'Topología lógica',
  Consultas: 'Consultas',
  Auditoria: 'Auditoría',
}

/** Los permisos con el nombre de su módulo, en el orden del catálogo. */
export function porModulo(permisos: Permiso[] = []): [modulo: string, permisos: Permiso[]][] {
  const grupos = new Map<string, Permiso[]>()
  for (const p of permisos) grupos.set(p.modulo, [...(grupos.get(p.modulo) ?? []), p])
  return [...grupos].map(([modulo, lista]) => [NOMBRES_MODULO[modulo] ?? modulo, lista])
}
