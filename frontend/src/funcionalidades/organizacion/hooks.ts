import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useMemo } from 'react'
import * as api from './api'
import type { DatosCustodio, DatosUnidad, Estado, FiltrosCustodios, Unidad, UnidadEnArbol } from './tipos'

const RAIZ = ['organizacion'] as const

function useUnidades(estado: Estado = 'todos', habilitado = true) {
  return useQuery({ queryKey: [...RAIZ, 'unidades', estado], queryFn: () => api.listarUnidades(estado), enabled: habilitado })
}

/** Ordena las unidades como árbol (cada una debajo de su superior). */
function armarArbol(unidades: Unidad[]): UnidadEnArbol[] {
  const ids = new Set(unidades.map((u) => u.id))
  const hijos = new Map<number | null, Unidad[]>()
  for (const u of unidades) {
    // Si su superior no está en la lista (filtrada), se muestra como raíz.
    const padre = u.padre_id !== null && ids.has(u.padre_id) ? u.padre_id : null
    hijos.set(padre, [...(hijos.get(padre) ?? []), u])
  }
  const resultado: UnidadEnArbol[] = []
  const recorrer = (padre: number | null, profundidad: number, ruta: string) => {
    for (const u of hijos.get(padre) ?? []) {
      const nombre = ruta ? `${ruta} / ${u.nombre}` : u.nombre
      resultado.push({ ...u, profundidad, ruta: nombre })
      recorrer(u.id, profundidad + 1, nombre)
    }
  }
  recorrer(null, 0, '')
  return resultado
}

export function useArbolUnidades(estado: Estado = 'todos', habilitado = true) {
  const consulta = useUnidades(estado, habilitado)
  const arbol = useMemo(() => (consulta.data ? armarArbol(consulta.data) : undefined), [consulta.data])
  return { ...consulta, arbol }
}

export function useCustodios(filtros: FiltrosCustodios) {
  return useQuery({ queryKey: [...RAIZ, 'custodios', filtros], queryFn: () => api.listarCustodios(filtros), placeholderData: keepPreviousData })
}

export const useCustodio = (id: number) => useQuery({ queryKey: [...RAIZ, 'custodio', id], queryFn: () => api.obtenerCustodio(id) })

/** Los ambientes cambian en Sedes y ambientes: se piden de nuevo cada vez que se abre. */
export const useAmbientesUnidad = (id: number) =>
  useQuery({ queryKey: [...RAIZ, 'ambientes', id], queryFn: () => api.listarAmbientesUnidad(id), staleTime: 0 })

/** Los cambios recargan organización, infraestructura (los ambientes muestran su unidad) y dispositivos (muestran su custodio). */
function useCambio<V, R>(fn: (v: V) => Promise<R>) {
  const cliente = useQueryClient()
  return useMutation({
    mutationFn: fn,
    onSuccess: () => {
      cliente.invalidateQueries({ queryKey: RAIZ })
      cliente.invalidateQueries({ queryKey: ['infraestructura'] })
      cliente.invalidateQueries({ queryKey: ['dispositivos'] })
    },
  })
}

export const useGuardarUnidad = () =>
  useCambio(({ id, datos }: { id?: number; datos: DatosUnidad }) => (id ? api.actualizarUnidad(id, datos) : api.crearUnidad(datos)))
export const useEstadoUnidad = () => useCambio(({ id, activar }: { id: number; activar: boolean }) => api.cambiarEstadoUnidad(id, activar))

export const useGuardarCustodio = () =>
  useCambio(({ id, datos }: { id?: number; datos: DatosCustodio }) => (id ? api.actualizarCustodio(id, datos) : api.crearCustodio(datos)))
export const useEstadoCustodio = () =>
  useCambio(({ id, activar }: { id: number; activar: boolean }) => api.cambiarEstadoCustodio(id, activar))
