import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from './api'
import type { DatosMantenimiento, DatosAlta, DatosAltaPorUbicar, DatosMontaje, DatosPropios, FiltrosDispositivos } from './tipos'

const RAIZ = ['dispositivos'] as const

export const useDispositivos = (filtros: FiltrosDispositivos, activo = true) =>
  useQuery({
    queryKey: [...RAIZ, 'lista', filtros],
    queryFn: () => api.listarDispositivos(filtros),
    placeholderData: keepPreviousData,
    enabled: activo,
  })

/** Ubicar un equipo por ubicar al soltarlo en un ambiente: refresca inventario, plano y topologías. */
export function useUbicarDispositivo() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: (v: { id: number; ambiente_id: number; plano_x?: number; plano_y?: number }) =>
      api.ubicarDispositivo(v.id, { ambiente_id: v.ambiente_id, plano_x: v.plano_x, plano_y: v.plano_y }),
    onSuccess: () =>
      Promise.all(['dispositivos', 'topologia', 'infraestructura', 'organizacion'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] }))),
  })
}

/** Quitar un equipo de su ambiente (vuelve al almacén): refresca inventario, plano y topologías. */
export function useDevolverAlmacen() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: (v: { id: number; motivo: string | null }) => api.devolverAlmacen(v.id, v.motivo),
    onSuccess: () =>
      Promise.all(['dispositivos', 'topologia', 'infraestructura', 'organizacion'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] }))),
  })
}

export const useDispositivo = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'ficha', id], queryFn: () => api.obtenerDispositivo(id), enabled: id > 0 })

/** Racks y gabinetes vigentes de un ambiente, donde se puede montar. */
export function useRacks(ambienteId: number | null) {
  const consulta = useQuery({
    queryKey: [...RAIZ, 'racks', ambienteId],
    queryFn: () =>
      api.listarDispositivos({ buscar: '', tipo_id: null, estado: null, pendientes: false, page: 1, ambiente_id: ambienteId, es_rack: true, por_pagina: 100 }),
    enabled: !!ambienteId,
  })
  return { ...consulta, data: consulta.data?.data.filter((r) => r.estado !== 'dado_de_baja') }
}

/** Un cambio del equipo se ve también en los planos y las topologías que lo muestran. */
function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: fn,
    onSuccess: () =>
      Promise.all(['dispositivos', 'topologia', 'infraestructura', 'organizacion'].map((raiz) => cliente.invalidateQueries({ queryKey: [raiz] }))),
  })
}

export const useRegistrarDispositivo = () => useCambio((datos: DatosAlta | DatosAltaPorUbicar) => api.registrarDispositivo(datos))

export const useActualizarDispositivo = () =>
  useCambio(({ id, datos }: { id: number; datos: DatosPropios & { version: number } }) => api.actualizarDispositivo(id, datos))

export const useEventos = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'eventos', id], queryFn: () => api.listarEventos(id), enabled: id > 0 })

export const useCambiarUbicacion = () =>
  useCambio(({ id, datos }: { id: number; datos: Parameters<typeof api.cambiarUbicacion>[1] }) => api.cambiarUbicacion(id, datos))
export const useCambiarEstado = () =>
  useCambio(({ id, datos }: { id: number; datos: Parameters<typeof api.cambiarEstado>[1] }) => api.cambiarEstado(id, datos))
export const useCambiarCustodio = () =>
  useCambio(({ id, datos }: { id: number; datos: Parameters<typeof api.cambiarCustodio>[1] }) => api.cambiarCustodio(id, datos))

export const useMantenimientos = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'mantenimientos', id], queryFn: () => api.listarMantenimientos(id), enabled: id > 0 })
export const useAdjuntos = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'adjuntos', id], queryFn: () => api.listarAdjuntos(id), enabled: id > 0 })

/** Fuera de la raíz: un adjunto no cambia, así que otros cambios del equipo no lo vuelven a pedir. */
export const useArchivoAdjunto = (adjuntoId: number) =>
  useQuery({ queryKey: ['archivo-adjunto', adjuntoId], queryFn: () => api.obtenerArchivo(adjuntoId), staleTime: Infinity })

export const useGuardarMantenimiento = () =>
  useCambio(({ id, mantenimientoId, datos }: { id: number; mantenimientoId: number | null; datos: DatosMantenimiento }) =>
    api.guardarMantenimiento(id, mantenimientoId, datos),
  )
export const useSubirAdjunto = () =>
  useCambio(({ id, mantenimientoId, archivo }: { id: number; mantenimientoId: number | null; archivo: File }) =>
    api.subirAdjunto(id, mantenimientoId, archivo),
  )
export const useEliminarAdjunto = () => useCambio((adjuntoId: number) => api.eliminarAdjunto(adjuntoId))

export const useMontarDispositivo = () =>
  useCambio(({ id, datos }: { id: number; datos: DatosMontaje & { motivo: string } }) => api.montarDispositivo(id, datos))

export const useActualizarInterfaz = () =>
  useCambio(({ id, interfazId, datos }: { id: number; interfazId: number; datos: { transceptor: string | null; direccion_mac: string | null; habilitada: boolean } }) =>
    api.actualizarInterfaz(id, interfazId, datos),
  )
