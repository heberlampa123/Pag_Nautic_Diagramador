import { api } from '@/api/cliente'
import { aParametros } from '@/lib/descargas'
import type { Paginado } from '@/funcionalidades/seguridad/administracion/tipos'
import type { Adjunto, DatosAlta, DatosAltaPorUbicar, DatosMantenimiento, DatosMontaje, DatosPropios, Dispositivo, EstadoDispositivo, Evento, FichaDispositivo, FiltrosDispositivos, Interfaz, Mantenimiento } from './tipos'

const URL = '/dispositivos'
const datos = <T>(r: { data: { data: T } }) => r.data.data

export const listarDispositivos = (filtros: FiltrosDispositivos) =>
  api.get<Paginado<Dispositivo>>(URL, { params: aParametros(filtros) }).then((r) => r.data)

export const obtenerDispositivo = (id: number) => api.get(`${URL}/${id}`).then(datos<FichaDispositivo>)
export const registrarDispositivo = (valores: DatosAlta | DatosAltaPorUbicar) => api.post(URL, valores).then(datos<FichaDispositivo>)
export const actualizarDispositivo = (id: number, valores: DatosPropios & { version: number }) =>
  api.put(`${URL}/${id}`, valores).then(datos<FichaDispositivo>)
export const montarDispositivo = (id: number, valores: DatosMontaje & { motivo: string }) =>
  api.put(`${URL}/${id}/montaje`, valores).then(datos<FichaDispositivo>)
export const listarEventos = (id: number) => api.get(`${URL}/${id}/eventos`).then(datos<Evento[]>)
export const cambiarUbicacion = (
  id: number,
  valores: DatosMontaje & { ambiente_id: number | null; motivo: string; plano_x?: number; plano_y?: number },
) =>
  api.put(`${URL}/${id}/ubicacion`, valores).then(datos<FichaDispositivo>)
export const cambiarEstado = (id: number, valores: { estado: EstadoDispositivo | null; motivo: string; referencia_baja: string | null }) =>
  api.put(`${URL}/${id}/estado`, valores).then(datos<FichaDispositivo>)
export const cambiarCustodio = (id: number, valores: { custodio_id: number | null; motivo: string }) =>
  api.put(`${URL}/${id}/custodio`, valores).then(datos<FichaDispositivo>)
export const listarMantenimientos = (id: number) => api.get(`${URL}/${id}/mantenimientos`).then(datos<Mantenimiento[]>)
export const guardarMantenimiento = (id: number, mantenimientoId: number | null, valores: DatosMantenimiento) =>
  (mantenimientoId
    ? api.put(`${URL}/${id}/mantenimientos/${mantenimientoId}`, valores)
    : api.post(`${URL}/${id}/mantenimientos`, valores)
  ).then(datos<Mantenimiento>)

export const listarAdjuntos = (id: number) => api.get(`${URL}/${id}/adjuntos`).then(datos<Adjunto[]>)
/** Sin mantenimiento: archivo del dispositivo. */
export const subirAdjunto = (id: number, mantenimientoId: number | null, archivo: File) => {
  const formulario = new FormData()
  formulario.append('archivo', archivo)
  const ruta = mantenimientoId ? `${URL}/${id}/mantenimientos/${mantenimientoId}/adjuntos` : `${URL}/${id}/adjuntos`
  return api.post(ruta, formulario).then(datos<Adjunto>)
}
export const eliminarAdjunto = (adjuntoId: number) => api.delete(`/adjuntos/${adjuntoId}`)

/** Contenido de un adjunto: la sesión viaja en la petición, no en un enlace. */
export const obtenerArchivo = (adjuntoId: number) => api.get<Blob>(`/adjuntos/${adjuntoId}`, { responseType: 'blob' }).then((r) => r.data)

/** Lo descarga con su nombre original. */
export async function descargarAdjunto(adjunto: Adjunto) {
  const url = URL_OBJETO.createObjectURL(await obtenerArchivo(adjunto.id))
  const enlace = Object.assign(document.createElement('a'), { href: url, download: adjunto.nombre })
  enlace.click()
  URL_OBJETO.revokeObjectURL(url)
}

/** Abre un PDF en otra pestaña para leerlo; si el navegador la bloquea, lo descarga. */
export async function abrirPdf(adjunto: Adjunto) {
  // La pestaña se abre antes de pedir el archivo: después el navegador la tomaría por emergente.
  const pestana = window.open('', '_blank')
  if (!pestana) return descargarAdjunto(adjunto)
  try {
    const archivo = await obtenerArchivo(adjunto.id)
    const url = URL_OBJETO.createObjectURL(new Blob([archivo], { type: 'application/pdf' }))
    pestana.location.href = url
    setTimeout(() => URL_OBJETO.revokeObjectURL(url), 60_000)
  } catch (e) {
    pestana.close()
    throw e
  }
}
const URL_OBJETO = globalThis.URL

export const actualizarInterfaz = (id: number, interfazId: number, valores: { transceptor: string | null; direccion_mac: string | null; habilitada: boolean }) =>
  api.put(`${URL}/${id}/interfaces/${interfazId}`, valores).then(datos<Interfaz>)

/** Lo contrario de ubicar: el equipo vuelve al almacén, sin cables ni IP. */
export const devolverAlmacen = (id: number, motivo: string | null) => api.put(`${URL}/${id}/almacen`, { motivo }).then(datos<FichaDispositivo>)

/** Ubica un equipo por ubicar al soltarlo en un ambiente: toma nombre (nomenclatura), estado «En uso» y lugar en el plano. */
export const ubicarDispositivo = (id: number, valores: { ambiente_id: number; plano_x?: number; plano_y?: number } & Partial<DatosMontaje>) =>
  api.put(`${URL}/${id}/ubicar`, valores).then(datos<FichaDispositivo>)
