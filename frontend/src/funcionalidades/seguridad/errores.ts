import { isAxiosError } from 'axios'

/** Errores de validación de Laravel por campo, o un mensaje general. */
export function leerErrores(error: unknown): { campos: Record<string, string>; general: string | null } {
  if (isAxiosError(error) && error.response) {
    const { errors, message } = error.response.data ?? {}
    if (errors) {
      const campos = Object.fromEntries(Object.entries(errors as Record<string, string[]>).map(([c, m]) => [c, m[0]]))
      return { campos, general: null }
    }
    // El servidor puede explicar el rechazo (por ejemplo, sin permiso en el destino de un traslado).
    if (error.response.status === 403)
      return { campos: {}, general: message && message !== 'This action is unauthorized.' ? message : 'No tiene permiso para esta acción.' }
    if (message) return { campos: {}, general: message }
  }
  return { campos: {}, general: 'No se pudo conectar con el servidor. Intente de nuevo.' }
}

/** Un solo mensaje para mostrar en un aviso (el general o el primero de los campos). */
export function mensajeError(error: unknown): string {
  const { campos, general } = leerErrores(error)
  return general ?? Object.values(campos)[0] ?? 'Ocurrió un error.'
}
