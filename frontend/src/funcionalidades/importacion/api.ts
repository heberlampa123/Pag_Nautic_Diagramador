import { api } from '@/api/cliente'
import { exportar } from '@/lib/descargas'
import type { Decision, Revision } from './tipos'

const URL = '/importacion'

export const descargarPlantilla = () => exportar(`${URL}/plantilla`, {}, 'xlsx')

export const descargarCorrecciones = (token: string) => exportar(`${URL}/${token}/correcciones`, {}, 'xlsx')

export function revisarArchivo(archivo: File) {
  const formulario = new FormData()
  formulario.append('archivo', archivo)
  return api.post<{ data: Revision }>(`${URL}/revisar`, formulario).then((r) => r.data.data)
}

export const confirmarImportacion = (token: string, decisiones: Record<number, Decision>) =>
  api.post<{ data: Revision }>(`${URL}/confirmar`, { token, decisiones }).then((r) => r.data.data)
