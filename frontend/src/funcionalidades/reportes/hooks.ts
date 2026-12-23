import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { api } from '@/api/cliente'
import { aParametros } from '@/lib/descargas'
import type { NombreReporte } from './tipos'

/** Un reporte con sus filtros. Siempre al abrirlo se pide de nuevo: los equipos cambian desde otras pantallas. */
export const useReporte = <T>(reporte: NombreReporte, filtros: object) =>
  useQuery({
    queryKey: ['reportes', reporte, filtros],
    queryFn: () => api.get<T>(`/reportes/${reporte}`, { params: aParametros(filtros) }).then((r) => r.data),
    placeholderData: keepPreviousData,
    staleTime: 0,
  })
