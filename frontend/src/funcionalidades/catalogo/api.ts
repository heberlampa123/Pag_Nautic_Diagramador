import { api } from '@/api/cliente'
import type { Paginado } from '@/funcionalidades/seguridad/administracion/tipos'
import type { Categoria, DatosModelo, DatosTipoCable, TipoCable, DatosTipo, FiltrosModelos, Marca, ModeloDispositivo, Nomenclatura, ObjetivoNombre, TipoDispositivo } from './tipos'

const URL = '/catalogo'
const datos = <T>(r: { data: { data: T } }) => r.data.data

export const listarCategorias = () => api.get(`${URL}/categorias`).then(datos<Categoria[]>)
export const crearCategoria = (nombre: string) => api.post(`${URL}/categorias`, { nombre }).then(datos<Categoria>)
export const actualizarCategoria = (id: number, nombre: string) => api.put(`${URL}/categorias/${id}`, { nombre }).then(datos<Categoria>)
export const eliminarCategoria = (id: number) => api.delete(`${URL}/categorias/${id}`)

export const listarTipos = (categoriaId: number | null) =>
  api.get(`${URL}/tipos`, { params: { categoria_id: categoriaId ?? undefined } }).then(datos<TipoDispositivo[]>)
export const obtenerTipo = (id: number) => api.get(`${URL}/tipos/${id}`).then(datos<TipoDispositivo>)
export const crearTipo = (valores: DatosTipo) => api.post(`${URL}/tipos`, valores).then(datos<TipoDispositivo>)
export const actualizarTipo = (id: number, valores: DatosTipo) => api.put(`${URL}/tipos/${id}`, valores).then(datos<TipoDispositivo>)
export const eliminarTipo = (id: number) => api.delete(`${URL}/tipos/${id}`)

export const listarTiposCable = () => api.get(`${URL}/tipos-cable`).then(datos<TipoCable[]>)
export const guardarTipoCable = ({ id, ...d }: DatosTipoCable & { id?: number }) =>
  (id ? api.put(`${URL}/tipos-cable/${id}`, d) : api.post(`${URL}/tipos-cable`, d)).then(datos<TipoCable>)
export const eliminarTipoCable = (id: number) => api.delete(`${URL}/tipos-cable/${id}`)

export const listarMarcas = () => api.get(`${URL}/marcas`).then(datos<Marca[]>)
export const crearMarca = (nombre: string) => api.post(`${URL}/marcas`, { nombre }).then(datos<Marca>)
export const actualizarMarca = (id: number, nombre: string) => api.put(`${URL}/marcas/${id}`, { nombre }).then(datos<Marca>)
export const eliminarMarca = (id: number) => api.delete(`${URL}/marcas/${id}`)

export const listarModelos = ({ buscar, marca_id, tipo_id, page, por_pagina, por_revisar }: FiltrosModelos) =>
  api
    .get<Paginado<ModeloDispositivo>>(`${URL}/modelos`, {
      params: { buscar: buscar || undefined, marca_id: marca_id ?? undefined, tipo_id: tipo_id ?? undefined, page, por_pagina, revision: por_revisar ? 'por_revisar' : undefined },
    })
    .then((r) => r.data)
export const obtenerModelo = (id: number) => api.get(`${URL}/modelos/${id}`).then(datos<ModeloDispositivo>)
export const crearModelo = (valores: DatosModelo) => api.post(`${URL}/modelos`, valores).then(datos<ModeloDispositivo>)
export const actualizarModelo = (id: number, valores: DatosModelo) => api.put(`${URL}/modelos/${id}`, valores).then(datos<ModeloDispositivo>)
export const aprobarModelo = (id: number) => api.post(`${URL}/modelos/${id}/aprobar`).then(datos<ModeloDispositivo>)
export const fusionarModelo = (id: number, destinoId: number) =>
  api.post(`${URL}/modelos/${id}/fusionar`, { destino_id: destinoId }).then(datos<ModeloDispositivo>)
export const eliminarModelo = (id: number) => api.delete(`${URL}/modelos/${id}`)

export const obtenerNomenclatura = () => api.get<Nomenclatura>(`${URL}/nomenclatura`).then((r) => r.data)
export const guardarConvencion = (objetivo: ObjetivoNombre, patron: string) => api.put(`${URL}/nomenclatura/${objetivo}`, { patron })
