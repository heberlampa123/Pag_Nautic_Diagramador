import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import * as api from './api'
import type { DatosModelo, DatosTipo, FiltrosModelos, ObjetivoNombre } from './tipos'

const RAIZ = ['catalogo'] as const

export const useCategorias = () => useQuery({ queryKey: [...RAIZ, 'categorias'], queryFn: api.listarCategorias })

export const useTipos = (categoriaId: number | null) =>
  useQuery({ queryKey: [...RAIZ, 'tipos', { categoriaId }], queryFn: () => api.listarTipos(categoriaId) })

export const useTipo = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'tipos', id], queryFn: () => api.obtenerTipo(id), enabled: id > 0 })

/** Los cambios recargan todo el catálogo (las listas muestran conteos). */
function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => cliente.invalidateQueries({ queryKey: RAIZ }) })
}

export const useGuardarCategoria = () =>
  useCambio(({ id, nombre }: { id?: number; nombre: string }) => (id ? api.actualizarCategoria(id, nombre) : api.crearCategoria(nombre)))
export const useEliminarCategoria = () => useCambio(api.eliminarCategoria)

export const useGuardarTipo = () =>
  useCambio(({ id, datos }: { id?: number; datos: DatosTipo }) => (id ? api.actualizarTipo(id, datos) : api.crearTipo(datos)))
export const useEliminarTipo = () => useCambio(api.eliminarTipo)

export const useTiposCable = () => useQuery({ queryKey: [...RAIZ, 'tipos-cable'], queryFn: api.listarTiposCable })
export const useGuardarTipoCable = () => useCambio(api.guardarTipoCable)
export const useEliminarTipoCable = () => useCambio(api.eliminarTipoCable)

export const useMarcas = () => useQuery({ queryKey: [...RAIZ, 'marcas'], queryFn: api.listarMarcas })

export const useGuardarMarca = () =>
  useCambio(({ id, nombre }: { id?: number; nombre: string }) => (id ? api.actualizarMarca(id, nombre) : api.crearMarca(nombre)))
export const useEliminarMarca = () => useCambio(api.eliminarMarca)

export const useModelos = (filtros: FiltrosModelos, enabled = true) =>
  useQuery({ queryKey: [...RAIZ, 'modelos', filtros], queryFn: () => api.listarModelos(filtros), placeholderData: keepPreviousData, enabled })

export const useModelo = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'modelos', id], queryFn: () => api.obtenerModelo(id), enabled: id > 0 })

export const useGuardarModelo = () =>
  useCambio(({ id, datos }: { id?: number; datos: DatosModelo }) => (id ? api.actualizarModelo(id, datos) : api.crearModelo(datos)))
export const useEliminarModelo = () => useCambio(api.eliminarModelo)
export const useAprobarModelo = () => useCambio(api.aprobarModelo)

/** También recarga los dispositivos: cambian de modelo. */
export function useFusionarModelo() {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: ({ id, destinoId }: { id: number; destinoId: number }) => api.fusionarModelo(id, destinoId),
    onSuccess: () => Promise.all([cliente.invalidateQueries({ queryKey: RAIZ }), cliente.invalidateQueries({ queryKey: ['dispositivos'] })]),
  })
}

export const useNomenclatura = () => useQuery({ queryKey: [...RAIZ, 'nomenclatura'], queryFn: api.obtenerNomenclatura })

export const useGuardarConvencion = () =>
  useCambio(({ objetivo, patron }: { objetivo: ObjetivoNombre; patron: string }) => api.guardarConvencion(objetivo, patron))
