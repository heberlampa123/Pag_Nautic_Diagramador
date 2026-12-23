import { api } from '@/api/cliente'
import type { DatosIp, DatosIpv6, DatosRouter, EstadoIp, DatosRedWifi, EstadoWifi, DiagramaLogico, DiagramaPiso, Posiciones, EnlaceLogico, PuertoLogico, Trazos, DestinoPing, ResultadoPing } from './tipos'

export const obtenerDiagramaPiso = (pisoId: number) => api.get(`/topologia/pisos/${pisoId}/fisico`).then((r) => r.data.data as DiagramaPiso)
/** Forma de un cable (coordenadas del plano del piso); sin puntos vuelve a la automática. */
export const guardarTrazo = (pisoId: number, enlace: string, puntos: { x: number; y: number }[]) =>
  api.put(`/topologia/pisos/${pisoId}/trazos`, { enlace, puntos }).then((r) => r.data.data as Trazos)

const urlLogico = (ambienteId: number) => `/topologia/ambientes/${ambienteId}/logico`
export const obtenerDiagramaLogico = (ambienteId: number) => api.get(urlLogico(ambienteId)).then((r) => r.data.data as DiagramaLogico)
export const guardarDiagramaLogico = (
  ambienteId: number,
  version: number,
  posiciones: Posiciones,
  agregados?: number[],
) => api.put(urlLogico(ambienteId), { version, posiciones, agregados }).then((r) => r.data.data as DiagramaLogico)

const URL_ENLACES = '/topologia/enlaces-logicos'
const enlace = (r: { data: { data: EnlaceLogico } }) => r.data.data

export const puertosLogicos = (dispositivoId: number, tipoCableId: number | null) =>
  api
    .get(`/topologia/dispositivos/${dispositivoId}/puertos-logicos`, { params: { tipo_cable_id: tipoCableId ?? undefined } })
    .then((r) => r.data.data as PuertoLogico[])
export const crearEnlaceLogico = (v: { tipo_cable_id: number; a: number; b: number; descripcion?: string | null }) =>
  api.post(URL_ENLACES, v).then(enlace)
export const obtenerEnlaceLogico = (id: number) => api.get(`${URL_ENLACES}/${id}`).then(enlace)
export const actualizarEnlaceLogico = (id: number, v: { tipo_cable_id: number; descripcion: string | null }) =>
  api.put(`${URL_ENLACES}/${id}`, v).then(enlace)
export const eliminarEnlaceLogico = (id: number) => api.delete(`${URL_ENLACES}/${id}`)

const urlWifi = (dispositivoId: number) => `/topologia/dispositivos/${dispositivoId}/wifi`
const wifi = (r: { data: { data: EstadoWifi } }) => r.data.data

export const obtenerWifi = (dispositivoId: number) => api.get(urlWifi(dispositivoId)).then(wifi)
export const crearRedWifi = (dispositivoId: number, v: DatosRedWifi) => api.post(`${urlWifi(dispositivoId)}/redes`, v).then(wifi)
export const editarRedWifi = (redId: number, v: DatosRedWifi) => api.put(`/topologia/redes-inalambricas/${redId}`, v).then(wifi)
export const eliminarRedWifi = (redId: number) => api.delete(`/topologia/redes-inalambricas/${redId}`)
export const claveRedWifi = (redId: number) =>
  api.get(`/topologia/redes-inalambricas/${redId}/clave`).then((r) => r.data.data.clave as string | null)
export const conectarWifi = (dispositivoId: number, redId: number, clave: string | null) =>
  api.put(`${urlWifi(dispositivoId)}/conexion`, { red_id: redId, clave }).then(wifi)
export const desconectarWifi = (dispositivoId: number) => api.delete(`${urlWifi(dispositivoId)}/conexion`).then(wifi)

const urlIp = (dispositivoId: number) => `/topologia/dispositivos/${dispositivoId}`
const ip = (r: { data: { data: EstadoIp | null } }) => r.data.data

export const obtenerIp = (dispositivoId: number) => api.get(`${urlIp(dispositivoId)}/ip`).then(ip)
export const guardarIp = (dispositivoId: number, v: DatosIp) => api.put(`${urlIp(dispositivoId)}/ip`, v).then(ip)
export const guardarIpv6 = (dispositivoId: number, v: DatosIpv6) => api.put(`${urlIp(dispositivoId)}/ipv6`, v).then(ip)
export const anotarMac = (dispositivoId: number, v: { interfaz_id: number; direccion_mac: string }) => api.put(`${urlIp(dispositivoId)}/mac`, v).then(ip)
export const guardarRedIpv6 = (dispositivoId: number, red: string | null) => api.put(`${urlIp(dispositivoId)}/router/ipv6`, { red }).then(ip)
export const guardarRouter = (dispositivoId: number, v: DatosRouter) => api.put(`${urlIp(dispositivoId)}/router`, v).then(ip)

/** Sin destino se prueba la salida a internet. */
export const probarConexion = (origen: number, destino: number | null) =>
  api.get<{ data: ResultadoPing }>(`/topologia/dispositivos/${origen}/ping`, { params: { destino: destino ?? undefined } }).then((r) => r.data.data)
export const buscarDestinosPing = (buscar: string) => api.get<{ data: DestinoPing[] }>('/topologia/ping/destinos', { params: { buscar } }).then((r) => r.data.data)
