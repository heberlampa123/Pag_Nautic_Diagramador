import axios from 'axios'

/**
 * Cliente HTTP de la API. Usa la sesión de Sanctum (cookie) y envía
 * el token CSRF automáticamente en cada petición.
 */
export const api = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

/** Debe llamarse antes de iniciar sesión para obtener la cookie CSRF. */
export const obtenerCsrf = () => axios.get('/sanctum/csrf-cookie', { withCredentials: true })
