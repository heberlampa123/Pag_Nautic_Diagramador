import { api } from '@/api/cliente'
import type { TipoAmbito } from '../tipos'
import type {
  Asignacion,
  DatosAsignacion,
  DatosPermisoExcepcional,
  DatosRol,
  DatosUsuario,
  FiltrosPermisosExcepcionales,
  FiltrosUsuarios,
  OpcionAmbito,
  Paginado,
  PasswordEntregada,
  Permiso,
  PermisoExcepcional,
  Rol,
  UsuarioAdmin,
} from './tipos'

const URL = '/seguridad'
const datos = <T>(r: { data: { data: T } }) => r.data.data
const entrega = (r: { data: { data: UsuarioAdmin; password_temporal: string } }): PasswordEntregada => ({ usuario: r.data.data, password: r.data.password_temporal })

// Usuarios
export const listarUsuarios = ({ buscar, estado, rol_id, page, por_pagina }: FiltrosUsuarios) =>
  api
    .get<Paginado<UsuarioAdmin>>(`${URL}/usuarios`, {
      params: { buscar: buscar || undefined, estado: estado === 'todos' ? undefined : estado, rol_id: rol_id ?? undefined, page, por_pagina },
    })
    .then((r) => r.data)

export const obtenerUsuario = (id: number) => api.get(`${URL}/usuarios/${id}`).then(datos<UsuarioAdmin>)
export const crearUsuario = (d: DatosUsuario) => api.post(`${URL}/usuarios`, d).then(entrega)
export const actualizarUsuario = (id: number, d: DatosUsuario) => api.put(`${URL}/usuarios/${id}`, d).then(datos<UsuarioAdmin>)
export const activarUsuario = (id: number) => api.post(`${URL}/usuarios/${id}/activar`).then(datos<UsuarioAdmin>)
export const desactivarUsuario = (id: number) => api.post(`${URL}/usuarios/${id}/desactivar`).then(datos<UsuarioAdmin>)
export const restablecerPassword = (id: number) => api.post(`${URL}/usuarios/${id}/restablecer-password`).then(entrega)
export const asignarRol = (id: number, d: DatosAsignacion) =>
  api.post(`${URL}/usuarios/${id}/asignaciones`, d).then(datos<Asignacion>)
export const quitarAsignacion = (id: number, asignacionId: number) =>
  api.delete(`${URL}/usuarios/${id}/asignaciones/${asignacionId}`)

// Roles y permisos
export const listarRoles = () => api.get(`${URL}/roles`).then(datos<Rol[]>)
export const obtenerRol = (id: number) => api.get(`${URL}/roles/${id}`).then(datos<Rol>)
export const crearRol = (d: DatosRol) => api.post(`${URL}/roles`, d).then(datos<Rol>)
export const actualizarRol = (id: number, d: DatosRol) => api.put(`${URL}/roles/${id}`, d).then(datos<Rol>)
export const eliminarRol = (id: number) => api.delete(`${URL}/roles/${id}`)
export const listarPermisos = () => api.get(`${URL}/permisos`).then(datos<Permiso[]>)
export const listarAmbitos = (tipo: Exclude<TipoAmbito, 'institucion'>) =>
  api.get(`${URL}/ambitos`, { params: { tipo } }).then(datos<OpcionAmbito[]>)

// Permisos excepcionales
export const listarPermisosExcepcionales = ({ buscar, estado, usuario_id, page }: FiltrosPermisosExcepcionales) =>
  api
    .get<Paginado<PermisoExcepcional>>(`${URL}/permisos-excepcionales`, {
      params: { buscar: buscar || undefined, estado: estado === 'todos' ? undefined : estado, usuario_id, page },
    })
    .then((r) => r.data)
export const obtenerPermisoExcepcional = (id: number) => api.get(`${URL}/permisos-excepcionales/${id}`).then(datos<PermisoExcepcional>)
export const otorgarPermisoExcepcional = (d: DatosPermisoExcepcional) =>
  api.post(`${URL}/permisos-excepcionales`, d).then(datos<PermisoExcepcional>)
export const revocarPermisoExcepcional = (id: number, motivo_revocacion: string) =>
  api.post(`${URL}/permisos-excepcionales/${id}/revocar`, { motivo_revocacion }).then(datos<PermisoExcepcional>)
export const listarUsuariosActivos = () =>
  api
    .get<Paginado<UsuarioAdmin>>(`${URL}/usuarios`, { params: { estado: 'activos', por_pagina: 100 } })
    .then((r) => r.data.data)
