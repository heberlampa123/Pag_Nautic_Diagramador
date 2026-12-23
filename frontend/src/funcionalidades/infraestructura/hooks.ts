import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from './api'
import type { DatosLugar, Nivel, Padre } from './tipos'

const RAIZ = ['infraestructura'] as const

export function useLugares(padre: Padre, bajas: boolean, habilitado = true) {
  return useQuery({
    queryKey: [...RAIZ, 'lista', padre?.nivel ?? 'raiz', padre?.id ?? 0, bajas],
    queryFn: () => api.listarLugares(padre, bajas),
    enabled: habilitado,
    placeholderData: keepPreviousData,
  })
}

export function useLugar(nivel: Nivel | null, id: number) {
  return useQuery({
    queryKey: [...RAIZ, 'lugar', nivel, id],
    queryFn: () => api.obtenerLugar(nivel!, id),
    enabled: !!nivel && id > 0,
  })
}

export function useTiposAmbiente(habilitado: boolean) {
  return useQuery({ queryKey: [...RAIZ, 'tipos'], queryFn: api.listarTiposAmbiente, enabled: habilitado, staleTime: Infinity })
}

/** Cualquier cambio recarga las listas y lugares (los conteos de los niveles superiores cambian). */
function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => cliente.invalidateQueries({ queryKey: RAIZ }) })
}

export const useCrearLugar = () => useCambio(({ padre, datos }: { padre: Padre; datos: DatosLugar }) => api.crearLugar(padre, datos))

export const useActualizarLugar = () =>
  useCambio(({ nivel, id, datos }: { nivel: Nivel; id: number; datos: DatosLugar }) => api.actualizarLugar(nivel, id, datos))

export const useDarDeBaja = () => useCambio(({ nivel, id }: { nivel: Nivel; id: number }) => api.darDeBajaLugar(nivel, id))

export const useReactivar = () => useCambio(({ nivel, id }: { nivel: Nivel; id: number }) => api.reactivarLugar(nivel, id))

export function useResumenPiso(id: number, habilitado: boolean) {
  return useQuery({ queryKey: [...RAIZ, 'resumen-piso', id], queryFn: () => api.resumenPiso(id), enabled: habilitado && id > 0, staleTime: 0 })
}

/** Copiar o trasladar un piso cambia planos, topologías y dispositivos: se recarga todo. */
export function useTrasladarPiso() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: ({ id, datos }: { id: number; datos: api.DatosTrasladoPiso }) => api.trasladarPiso(id, datos),
    onSuccess: () => cliente.invalidateQueries(),
  })
}
