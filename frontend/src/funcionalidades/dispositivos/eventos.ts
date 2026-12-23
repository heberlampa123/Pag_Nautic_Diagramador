import { Cable, CircleDot, MapPin, PackagePlus, RefreshCw, Tag, Unplug, UserRound, Wrench, type LucideIcon } from 'lucide-react'
import type { TonoPildora } from '@/componentes/comunes/Pildora'
import type { TipoEvento } from './tipos'

/** Nombre, ícono y color de cada movimiento, iguales en el historial del equipo y en los reportes. */
export const EVENTOS: Record<TipoEvento, { texto: string; icono: LucideIcon; tono: TonoPildora }> = {
  alta: { texto: 'Alta', icono: PackagePlus, tono: 'verde' },
  cambio_ubicacion: { texto: 'Ubicación', icono: MapPin, tono: 'azul' },
  cambio_estado: { texto: 'Estado', icono: CircleDot, tono: 'ambar' },
  cambio_custodio: { texto: 'Custodio', icono: UserRound, tono: 'violeta' },
  mantenimiento: { texto: 'Mantenimiento', icono: Wrench, tono: 'naranja' },
  reemplazo: { texto: 'Reemplazo', icono: RefreshCw, tono: 'rosa' },
  conexion: { texto: 'Conexión', icono: Cable, tono: 'cian' },
  desconexion: { texto: 'Desconexión', icono: Unplug, tono: 'rojo' },
  fusion_modelo: { texto: 'Modelo', icono: Tag, tono: 'gris' },
}
