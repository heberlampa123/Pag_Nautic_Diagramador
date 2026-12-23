import { isAxiosError } from 'axios'
import { api, obtenerCsrf } from '@/api/cliente'
import type { DatosCambioPassword, DatosInicioSesion, UsuarioActual } from './tipos'

export async function iniciarSesion(datos: DatosInicioSesion): Promise<UsuarioActual> {
  await obtenerCsrf()
  const { data } = await api.post<{ data: UsuarioActual }>('/auth/iniciar-sesion', datos)
  return data.data
}

export async function cerrarSesion(): Promise<void> {
  await api.post('/auth/cerrar-sesion')
}

/** Devuelve el usuario actual o null si no hay sesión. */
export async function obtenerUsuarioActual(): Promise<UsuarioActual | null> {
  try {
    const { data } = await api.get<{ data: UsuarioActual }>('/auth/usuario')
    return data.data
  } catch (error) {
    if (isAxiosError(error) && error.response?.status === 401) return null
    throw error
  }
}

export async function cambiarPassword(datos: DatosCambioPassword): Promise<UsuarioActual> {
  const { data } = await api.put<{ data: UsuarioActual }>('/auth/password', datos)
  return data.data
}
