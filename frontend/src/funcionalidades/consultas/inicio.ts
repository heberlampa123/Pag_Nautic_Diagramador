import { useQuery } from '@tanstack/react-query'
import { api } from '@/api/cliente'
import type { EstadoDispositivo, TipoEvento } from '@/funcionalidades/dispositivos/tipos'

export type Estados = Partial<Record<EstadoDispositivo, number>>

export interface EdificioInicio {
  id: number
  nombre: string
  sede: string
  pisos: { nivel: number; nombre: string; estados: Estados }[]
}

export interface Movimiento {
  id: number
  tipo_evento: TipoEvento
  ocurrido_en: string
  autor: string | null
  dispositivo: { id: number; nombre: string; icono: string }
  otro: string | null
  destino: string | null
  estado_nuevo: EstadoDispositivo | null
}

export interface ResumenInicio {
  equipos: { total: number; por_ubicar: number; sin_codigo: number; estados: Estados }
  puertos: { total: number; ocupados: number }
  edificios: EdificioInicio[]
  tipos: { id: number; nombre: string; icono: string; total: number }[]
  atencion: { id: number; nombre: string; icono: string; estado: EstadoDispositivo; lugar: string | null }[]
  movimientos: Movimiento[]
}

/** Bajo la raíz «dispositivos»: cualquier cambio de un equipo actualiza el inicio. */
export const useInicio = (activo: boolean) =>
  useQuery({
    queryKey: ['dispositivos', 'inicio'],
    queryFn: () => api.get<{ data: ResumenInicio }>('/inicio').then((r) => r.data.data),
    enabled: activo,
  })
