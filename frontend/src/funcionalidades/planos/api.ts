import { api } from '@/api/cliente'
import type { Dibujo } from './dibujo'
import type { DisposicionContenedor, Plano, PosicionDispositivo } from './tipos'

const url = (pisoId: number) => `/infraestructura/pisos/${pisoId}/plano`
const datos = (r: { data: { data: Plano } }) => r.data.data

export const obtenerPlano = (pisoId: number) => api.get(url(pisoId)).then(datos)

export const guardarPlano = (
  pisoId: number,
  version: number,
  ambientes: DisposicionContenedor[],
  dispositivos: PosicionDispositivo[],
  fondo?: { x: number; y: number; ancho: number },
) => api.put(url(pisoId), { version, ambientes, dispositivos, fondo }).then(datos)

export const obtenerFondo = (pisoId: number) => api.get<Blob>(`${url(pisoId)}/fondo`, { responseType: 'blob' }).then((r) => r.data)

export function subirFondo(pisoId: number, imagen: Blob, nombre: string) {
  const formulario = new FormData()
  formulario.append('archivo', imagen, nombre)
  return api.post(`${url(pisoId)}/fondo`, formulario).then(datos)
}

export const guardarDibujo = (pisoId: number, version: number, { posiciones, ...dibujo }: Dibujo) =>
  api.put(`${url(pisoId)}/dibujo`, { version, dibujo, ...posiciones }).then(datos)

export const quitarFondo = (pisoId: number) => api.delete(`${url(pisoId)}/fondo`).then(datos)

export const copiarPlano = (pisoId: number, origenId: number) =>
  api
    .post<{ data: Plano; copiados: number }>(`${url(pisoId)}/copiar`, {
      piso_id: origenId,
    })
    .then((r) => r.data)
