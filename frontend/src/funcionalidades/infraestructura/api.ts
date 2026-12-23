import { api } from '@/api/cliente'
import { NIVELES, type DatosLugar, type Lugar, type Nivel, type Padre, type TipoAmbiente } from './tipos'

const URL = '/infraestructura'
const datos = <T>(r: { data: { data: T } }) => r.data.data

/** URL de la lista de un nivel: /sedes, o dentro del padre (ej. /edificios/3/pisos). */
function urlLista(padre: Padre) {
  if (!padre) return `${URL}/sedes`
  const hijo = NIVELES[padre.nivel].hijo!
  return `${URL}/${NIVELES[padre.nivel].ruta}/${padre.id}/${NIVELES[hijo].ruta}`
}

const urlLugar = (nivel: Nivel, id: number) => `${URL}/${NIVELES[nivel].ruta}/${id}`

export const listarLugares = (padre: Padre, bajas: boolean) =>
  api.get(urlLista(padre), { params: { bajas: bajas ? 1 : undefined } }).then(datos<Lugar[]>)

export const obtenerLugar = (nivel: Nivel, id: number) => api.get(urlLugar(nivel, id)).then(datos<Lugar>)

export const crearLugar = (padre: Padre, valores: DatosLugar) => api.post(urlLista(padre), valores).then(datos<Lugar>)

export const actualizarLugar = (nivel: Nivel, id: number, valores: DatosLugar) =>
  api.put(urlLugar(nivel, id), valores).then(datos<Lugar>)

export const darDeBajaLugar = (nivel: Nivel, id: number) => api.post(`${urlLugar(nivel, id)}/baja`).then(datos<Lugar>)

export const reactivarLugar = (nivel: Nivel, id: number) => api.post(`${urlLugar(nivel, id)}/reactivar`).then(datos<Lugar>)

export const listarTiposAmbiente = () => api.get(`${URL}/tipos-ambiente`).then(datos<TipoAmbiente[]>)

interface ResumenPiso {
  ambientes: number
  dispositivos: number
  racks: number
  cables: number
  cables_externos: number
  tiene_fondo: boolean
  tiene_dibujo: boolean
}

export interface DatosTrasladoPiso {
  accion: 'copiar' | 'trasladar' | 'intercambiar'
  destino_piso_id?: number
  nuevo_piso?: { edificio_id: number; nombre: string; nivel: number | null }
  motivo?: string
  renombrar?: boolean
  dar_de_baja_origen?: boolean
}

interface ResultadoTrasladoPiso {
  piso: { id: number; nombre: string; edificio_id: number }
  ambientes: number
  dispositivos: number
  renombrados: number
}

export const resumenPiso = (id: number) => api.get(`${URL}/pisos/${id}/traslado`).then(datos<ResumenPiso>)

export const trasladarPiso = (id: number, valores: DatosTrasladoPiso) =>
  api.post(`${URL}/pisos/${id}/traslado`, valores).then(datos<ResultadoTrasladoPiso>)
