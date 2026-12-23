import { api } from '@/api/cliente'
import type { CableadoVertical, DestinosPiso, EdificioLista, MapaEdificio } from './tipos'

export const listarEdificios = () => api.get('/topologia/edificios').then((r) => r.data.data as EdificioLista[])
export const obtenerMapa = (edificioId: number) =>
  api.get(`/topologia/edificios/${edificioId}/mapa`).then((r) => r.data.data as MapaEdificio)
export const obtenerCableadoVertical = (edificioId: number) =>
  api.get(`/topologia/edificios/${edificioId}/cableado-vertical`).then((r) => r.data.data as CableadoVertical)
export const obtenerDestinosCable = (edificioId: number, tipoCableId: number) =>
  api.get(`/topologia/edificios/${edificioId}/destinos-cable`, { params: { tipo_cable_id: tipoCableId } }).then((r) => r.data.data as DestinosPiso[])
