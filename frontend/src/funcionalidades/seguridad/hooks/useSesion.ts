import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { cambiarPassword, cerrarSesion, iniciarSesion, obtenerUsuarioActual } from '../api'

export const CLAVE_SESION = ['sesion'] as const

/** Usuario con sesión iniciada; `usuario` es null si no hay sesión. */
export function useSesion() {
  const consulta = useQuery({
    queryKey: CLAVE_SESION,
    queryFn: obtenerUsuarioActual,
    staleTime: Infinity,
    retry: false,
  })
  return { usuario: consulta.data ?? null, cargando: consulta.isPending }
}

export function useIniciarSesion() {
  const clienteConsultas = useQueryClient()
  return useMutation({
    mutationFn: iniciarSesion,
    onSuccess: (usuario) => clienteConsultas.setQueryData(CLAVE_SESION, usuario),
  })
}

export function useCerrarSesion() {
  const clienteConsultas = useQueryClient()
  return useMutation({
    mutationFn: cerrarSesion,
    onSettled: () => {
      // La sesión pasa a null (las rutas protegidas llevan al login) y se descarta
      // el resto de lo cargado. No se usa clear(): borraría la consulta de la sesión
      // que observan las pantallas y no se enterarían del cierre.
      clienteConsultas.setQueryData(CLAVE_SESION, null)
      clienteConsultas.removeQueries({ predicate: (q) => q.queryKey[0] !== CLAVE_SESION[0] })
    },
  })
}

export function useCambiarPassword() {
  const clienteConsultas = useQueryClient()
  return useMutation({
    mutationFn: cambiarPassword,
    onSuccess: (usuario) => clienteConsultas.setQueryData(CLAVE_SESION, usuario),
  })
}
