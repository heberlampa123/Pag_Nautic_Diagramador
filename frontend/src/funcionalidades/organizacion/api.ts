import { api } from '@/api/cliente'
import type { Paginado } from '@/funcionalidades/seguridad/administracion/tipos'
import type { AmbienteUnidad, Custodio, DatosCustodio, DatosUnidad, Estado, FiltrosCustodios, Unidad } from './tipos'

const URL = '/organizacion'
const datos = <T>(r: { data: { data: T } }) => r.data.data
const estado = (e: Estado) => (e === 'todos' ? undefined : e)

export const listarUnidades = (e: Estado) => api.get(`${URL}/unidades`, { params: { estado: estado(e) } }).then(datos<Unidad[]>)
export const crearUnidad = (valores: DatosUnidad) => api.post(`${URL}/unidades`, valores).then(datos<Unidad>)
export const actualizarUnidad = (id: number, valores: DatosUnidad) => api.put(`${URL}/unidades/${id}`, valores).then(datos<Unidad>)
export const cambiarEstadoUnidad = (id: number, activar: boolean) =>
  api.post(`${URL}/unidades/${id}/${activar ? 'activar' : 'desactivar'}`).then(datos<Unidad>)
export const listarAmbientesUnidad = (id: number) => api.get(`${URL}/unidades/${id}/ambientes`).then(datos<AmbienteUnidad[]>)

export const listarCustodios = ({ buscar, unidad_id, edificio_id, estado: e, page, por_pagina }: FiltrosCustodios) =>
  api
    .get<Paginado<Custodio>>(`${URL}/custodios`, {
      params: { buscar: buscar || undefined, unidad_id: unidad_id ?? undefined, edificio_id, estado: estado(e), page, por_pagina },
    })
    .then((r) => r.data)
export const obtenerCustodio = (id: number) => api.get(`${URL}/custodios/${id}`).then(datos<Custodio>)
export const crearCustodio = (valores: DatosCustodio) => api.post(`${URL}/custodios`, valores).then(datos<Custodio>)
export const actualizarCustodio = (id: number, valores: DatosCustodio) => api.put(`${URL}/custodios/${id}`, valores).then(datos<Custodio>)
export const cambiarEstadoCustodio = (id: number, activar: boolean) =>
  api.post(`${URL}/custodios/${id}/${activar ? 'activar' : 'desactivar'}`).then(datos<Custodio>)
