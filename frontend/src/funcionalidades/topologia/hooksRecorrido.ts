import { useQuery } from '@tanstack/react-query'
import { api } from '@/api/cliente'
import type { Recorrido } from './tipos'

const obtenerRecorrido = (conexionId: number) => api.get(`/conexiones/${conexionId}/recorrido`).then((r) => r.data.data as Recorrido)

/** Cadena completa del enlace de un cable (RF-21). */
export const useRecorrido = (conexionId: number | null) =>
  useQuery({ queryKey: ['topologia', 'recorrido', conexionId], queryFn: () => obtenerRecorrido(conexionId!), enabled: !!conexionId })
