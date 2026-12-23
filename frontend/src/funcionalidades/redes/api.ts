import { api } from '@/api/cliente'
import type { DatosRed, DetalleRed, IpLibres, PlanRedes, RouterDestino } from './tipos'

const URL = '/direccionamiento'

export const obtenerPlan = () => api.get(`${URL}/plan`).then((r) => r.data.data as PlanRedes)
export const obtenerRed = (id: number) => api.get(`${URL}/plan/${id}`).then((r) => r.data.data as DetalleRed)
export const guardarRed = (id: number | null, v: DatosRed) =>
  (id ? api.put(`${URL}/subredes/${id}`, v) : api.post(`${URL}/subredes`, v)).then((r) => r.data.data as { id: number; red: string })
export const eliminarRed = (id: number) => api.delete(`${URL}/subredes/${id}`)
export const listarRouters = (redId: number) => api.get(`${URL}/plan/${redId}/routers`).then((r) => r.data.data as RouterDestino[])
export const usarEnRouter = (redId: number, dispositivoId: number) => api.put(`${URL}/plan/${redId}/router`, { dispositivo_id: dispositivoId })
export const reservarIp = (redId: number, v: { direccion: string; motivo: string }) => api.post(`${URL}/subredes/${redId}/reservas`, v)
export const quitarReserva = (id: number) => api.delete(`${URL}/reservas/${id}`)
export const obtenerLibres = (dispositivoId: number) => api.get(`/topologia/dispositivos/${dispositivoId}/ip/libres`).then((r) => r.data.data as IpLibres | null)
