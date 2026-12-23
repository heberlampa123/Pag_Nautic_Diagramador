import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from './api'
import type { DatosCable, DatosConectar, Tramo } from './tipos'

const RAIZ_CONEXIONES = ['conexiones'] as const

export const useConexiones = (dispositivoId: number, historial: boolean) =>
  useQuery({ queryKey: [...RAIZ_CONEXIONES, dispositivoId, historial], queryFn: () => api.listarConexiones(dispositivoId, historial) })

export const usePuertosDisponibles = (dispositivoId: number | null, tipoCableId: number | null, tramo: Tramo | null) =>
  useQuery({
    queryKey: [...RAIZ_CONEXIONES, 'puertos', dispositivoId, tipoCableId, tramo],
    queryFn: () => api.puertosDisponibles(dispositivoId!, tipoCableId, tramo),
    enabled: !!dispositivoId,
  })

/** Una conexión cambia ambos equipos, su historial y los diagramas. */
function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: fn,
    onSuccess: () =>
      Promise.all(['conexiones', 'dispositivos', 'topologia'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] }))),
  })
}

export const useConectar = () =>
  useCambio((v: { reemplaza: number | null; datos: DatosConectar }) =>
    v.reemplaza ? api.reemplazar(v.reemplaza, v.datos) : api.conectar(v.datos),
  )
export const useCompletar = () => useCambio((v: { id: number; datos: DatosCable }) => api.completar(v.id, v.datos))
export const useDesconectar = () => useCambio((v: { id: number; motivo: string | null }) => api.desconectar(v.id, v.motivo))
