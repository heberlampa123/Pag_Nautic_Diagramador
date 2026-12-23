import { isAxiosError } from 'axios'
import { mensajeError } from '@/funcionalidades/seguridad/errores'

export function errores(err: unknown): Record<string, string> {
  if (isAxiosError(err) && err.response?.status === 422 && err.response.data?.errors) {
    const lista = err.response.data.errors as Record<string, string[]>
    return Object.fromEntries(Object.entries(lista).map(([k, v]) => [k, v[0]]))
  }
  return { general: mensajeError(err) }
}
