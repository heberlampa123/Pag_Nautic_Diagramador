import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { api } from '@/api/cliente'
import type { Paginado } from '@/funcionalidades/seguridad/administracion/tipos'
import { aParametros } from '@/lib/descargas'
import type { DetalleRegistro, FiltrosAuditoria, Grupo, OpcionesAuditoria, Registro } from './tipos'

const URL = '/auditoria'

/** Cada pantalla deja registros nuevos: la lista se pide siempre al abrirla. */
export const useAuditoria = (filtros: FiltrosAuditoria & { grupo: Grupo }) =>
  useQuery({
    queryKey: ['auditoria', 'lista', filtros],
    queryFn: () => api.get<Paginado<Registro>>(URL, { params: aParametros(filtros) }).then((r) => r.data),
    placeholderData: keepPreviousData,
    staleTime: 0,
  })

export const useOpcionesAuditoria = (grupo: Grupo) =>
  useQuery({
    queryKey: ['auditoria', 'opciones', grupo],
    queryFn: () => api.get<{ data: OpcionesAuditoria }>(`${URL}/opciones`, { params: { grupo } }).then((r) => r.data.data),
  })

/** Un registro no cambia nunca. */
export const useRegistro = (id: number) =>
  useQuery({
    queryKey: ['auditoria', 'registro', id],
    queryFn: () => api.get<{ data: DetalleRegistro }>(`${URL}/${id}`).then((r) => r.data.data),
    staleTime: Infinity,
  })
