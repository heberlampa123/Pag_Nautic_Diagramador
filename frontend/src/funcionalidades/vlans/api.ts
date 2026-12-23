import { api } from '@/api/cliente'
import type { EstadoIp } from '@/funcionalidades/topologia/tipos'
import type { DatosRedVlan, DatosVlan, DatosVlanPuerto, DetalleVlan, Dominio, PedidoVlan, PlanVlan, VlanRegistrada } from './tipos'

const URL = '/direccionamiento/vlans'

export const listarVlans = () => api.get(URL).then((r) => r.data.data as VlanRegistrada[])
export const listarDominios = () => api.get('/direccionamiento/dominios').then((r) => r.data.data as Dominio[])
export const guardarVlan = (id: number | null, v: DatosVlan) =>
  (id ? api.put(`${URL}/${id}`, v) : api.post(URL, v)).then((r) => r.data.data as VlanRegistrada)
export const eliminarVlan = (id: number) => api.delete(`${URL}/${id}`)
export const configurarPuerto = (dispositivoId: number, interfazId: number, v: DatosVlanPuerto) =>
  api.put(`/direccionamiento/dispositivos/${dispositivoId}/interfaces/${interfazId}/vlan`, v)
/** Color real de los cables; null vuelve al de su tipo. */
export const colorearCables = (conexiones: number[], color: string | null) => api.put('/conexiones/color', { conexiones, color })

const urlEquipo = (dispositivoId: number) => `/topologia/dispositivos/${dispositivoId}`
export const equiposVlan = (vlanId: number) => api.get(`${URL}/${vlanId}/equipos`).then((r) => r.data.data as DetalleVlan)
export const planVlan = (dispositivoId: number, p: PedidoVlan) =>
  api.get(`${urlEquipo(dispositivoId)}/vlan/plan`, { params: 'reparar' in p ? { reparar: 1 } : { vlan_id: p.vlanId } }).then((r) => r.data.data as PlanVlan)
export const asignarVlan = (dispositivoId: number, p: PedidoVlan) =>
  api.put(`${urlEquipo(dispositivoId)}/vlan`, 'reparar' in p ? p : { vlan_id: p.vlanId }).then((r) => r.data.data as EstadoIp | null)
export const sugerirRedVlan = (dispositivoId: number, vlanId: number) =>
  api.get(`${urlEquipo(dispositivoId)}/redes-vlan/${vlanId}/sugerencia`).then((r) => r.data.data as DatosRedVlan)
export const guardarRedVlan = (dispositivoId: number, vlanId: number, v: DatosRedVlan) => api.put(`${urlEquipo(dispositivoId)}/redes-vlan/${vlanId}`, v)
export const quitarRedVlan = (dispositivoId: number, vlanId: number) => api.delete(`${urlEquipo(dispositivoId)}/redes-vlan/${vlanId}`)
