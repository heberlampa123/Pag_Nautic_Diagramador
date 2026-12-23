import { isAxiosError } from 'axios'
import { api } from '@/api/cliente'

export type Formato = 'xlsx' | 'csv' | 'pdf' | 'html'

/** Filtros de una pantalla como parámetros de la dirección: solo los elegidos. */
export const aParametros = (filtros: object) =>
  Object.fromEntries(
    Object.entries(filtros)
      .filter(([, v]) => v !== null && v !== undefined && v !== '' && v !== false)
      .map(([k, v]) => [k, v === true ? 1 : v]),
  )

async function pedir(url: string, filtros: object, formato: Formato) {
  try {
    return await api.get<Blob>(url, { params: { ...aParametros(filtros), formato }, responseType: 'blob' })
  } catch (error) {
    // El mensaje del servidor llega como archivo: se lee para mostrarlo.
    if (isAxiosError(error) && error.response?.data instanceof Blob) {
      error.response.data = JSON.parse(await error.response.data.text().catch(() => '{}'))
    }
    throw error
  }
}

/** Descarga en Excel, CSV o PDF lo que muestra una pantalla con sus filtros. */
export async function exportar(url: string, filtros: object, formato: Formato) {
  const { data, headers } = await pedir(url, filtros, formato)
  const enlace = URL.createObjectURL(data)
  const nombre = /filename="?([^";]+)/.exec(String(headers['content-disposition']))?.[1] ?? `reporte.${formato}`
  Object.assign(document.createElement('a'), { href: enlace, download: nombre }).click()
  URL.revokeObjectURL(enlace)
}

/** El navegador no dejó abrir la pestaña de impresión. */
export class PestanaBloqueada extends Error {}

/** Abre la hoja en otra pestaña, con el cuadro de impresión. La pestaña queda abierta para revisarla o imprimir de nuevo. */
export async function imprimir(url: string, filtros: object) {
  // Se abre al presionar, antes de pedir los datos: después, el navegador la bloquearía como emergente.
  const pestana = window.open('', '_blank')
  if (!pestana) throw new PestanaBloqueada('El navegador bloqueó la pestaña de impresión: permita las ventanas emergentes de este sitio.')
  pestana.document.title = 'Preparando impresión…'
  pestana.document.body.textContent = 'Preparando la hoja…'
  try {
    const html = await (await pedir(url, filtros, 'html')).data.text()
    if (pestana.closed) return
    pestana.document.open()
    pestana.document.write(html)
    pestana.document.close()
    // Con el logo ya cargado.
    await Promise.all([...pestana.document.images].map((i) => i.decode().catch(() => {})))
    pestana.focus()
    pestana.print()
  } catch (error) {
    pestana.close()
    throw error
  }
}
