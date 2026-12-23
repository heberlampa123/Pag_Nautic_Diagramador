import { api } from '@/api/cliente'
import type { Conexion, DatosCable, DatosConectar, PuertoDisponible, Tramo } from './tipos'

const datos = <T>(r: { data: { data: T } }) => r.data.data
const limpiar = (v: DatosConectar) => ({
  ...v,
  a: { interfaz_id: v.a.interfaz_id, cara: v.a.cara === 'unica' ? null : v.a.cara },
  b: { interfaz_id: v.b.interfaz_id, cara: v.b.cara === 'unica' ? null : v.b.cara },
})

export const listarConexiones = (dispositivoId: number, historial: boolean) =>
  api.get(`/dispositivos/${dispositivoId}/conexiones`, { params: { historial: historial ? 1 : undefined } }).then(datos<Conexion[]>)
export const puertosDisponibles = (dispositivoId: number, tipoCableId: number | null, tramo: Tramo | null) =>
  api
    .get(`/dispositivos/${dispositivoId}/puertos-disponibles`, {
      params: { tipo_cable_id: tipoCableId ?? undefined, tramo: tramo ?? undefined },
    })
    .then(datos<{ puede_conectar: boolean; puede_vlan: boolean; puertos: PuertoDisponible[] }>)
export const conectar = (v: DatosConectar) => api.post('/conexiones', limpiar(v)).then(datos<Conexion>)
export const reemplazar = (id: number, v: DatosConectar) => api.post(`/conexiones/${id}/reemplazar`, limpiar(v)).then(datos<Conexion>)
export const completar = (id: number, v: DatosCable) => api.put(`/conexiones/${id}`, v).then(datos<Conexion>)
export const desconectar = (id: number, motivo: string | null) =>
  api.post(`/conexiones/${id}/desconectar`, { motivo }).then(datos<Conexion>)
export const etiquetaPropuesta = (id: number) => api.get(`/conexiones/${id}/etiqueta-propuesta`).then(datos<{ etiqueta: string }>)
