import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CLAVE_SESION } from '../hooks/useSesion'
import type { TipoAmbito } from '../tipos'
import * as api from './api'
import type { DatosAsignacion, DatosRol, DatosUsuario, FiltrosPermisosExcepcionales, FiltrosUsuarios } from './tipos'

const CLAVES = {
  usuarios: ['seguridad', 'usuarios'] as const,
  usuario: (id: number) => ['seguridad', 'usuarios', id] as const,
  roles: ['seguridad', 'roles'] as const,
  rol: (id: number) => ['seguridad', 'roles', id] as const,
}

/** Tras un cambio se recarga lo de seguridad y la sesión (por si cambiaron los propios permisos). */
function useRecargar() {
  const cliente = useQueryClient()
  return () => {
    cliente.invalidateQueries({ queryKey: ['seguridad'] })
    cliente.invalidateQueries({ queryKey: CLAVE_SESION })
  }
}

// Usuarios
export const useUsuarios = (filtros: FiltrosUsuarios) =>
  useQuery({ queryKey: [...CLAVES.usuarios, filtros], queryFn: () => api.listarUsuarios(filtros), placeholderData: keepPreviousData })

export const useUsuario = (id: number) => useQuery({ queryKey: CLAVES.usuario(id), queryFn: () => api.obtenerUsuario(id) })

/** Con `gcTime: 0` la contraseña generada no queda en memoria al cerrar la ventana. */
export function useCrearUsuario() {
  return useMutation({ mutationFn: api.crearUsuario, onSuccess: useRecargar(), gcTime: 0 })
}

export function useAccionesUsuario(id: number) {
  const onSuccess = useRecargar()
  return {
    actualizar: useMutation({ mutationFn: (d: DatosUsuario) => api.actualizarUsuario(id, d), onSuccess }),
    activar: useMutation({ mutationFn: () => api.activarUsuario(id), onSuccess }),
    desactivar: useMutation({ mutationFn: () => api.desactivarUsuario(id), onSuccess }),
    restablecer: useMutation({ mutationFn: () => api.restablecerPassword(id), onSuccess, gcTime: 0 }),
    asignar: useMutation({ mutationFn: (d: DatosAsignacion) => api.asignarRol(id, d), onSuccess }),
    quitar: useMutation({ mutationFn: (asignacionId: number) => api.quitarAsignacion(id, asignacionId), onSuccess }),
  }
}

// Roles y permisos
export const useRoles = () => useQuery({ queryKey: CLAVES.roles, queryFn: api.listarRoles })

export const useRol = (id: number) =>
  useQuery({ queryKey: CLAVES.rol(id), queryFn: () => api.obtenerRol(id), enabled: id > 0 })

export const usePermisos = () =>
  useQuery({ queryKey: ['seguridad', 'permisos'], queryFn: api.listarPermisos, staleTime: Infinity })

export const useAmbitos = (tipo: TipoAmbito) =>
  useQuery({
    queryKey: ['seguridad', 'ambitos', tipo],
    queryFn: () => api.listarAmbitos(tipo as Exclude<TipoAmbito, 'institucion'>),
    enabled: tipo !== 'institucion',
  })

export function useCrearRol() {
  return useMutation({ mutationFn: api.crearRol, onSuccess: useRecargar() })
}

export function useAccionesRol(id: number) {
  const onSuccess = useRecargar()
  return { actualizar: useMutation({ mutationFn: (d: DatosRol) => api.actualizarRol(id, d), onSuccess }) }
}

export function useEliminarRol() {
  return useMutation({ mutationFn: api.eliminarRol, onSuccess: useRecargar() })
}

// Permisos excepcionales
export const usePermisosExcepcionales = (filtros: FiltrosPermisosExcepcionales) =>
  useQuery({
    queryKey: ['seguridad', 'permisos-excepcionales', filtros],
    queryFn: () => api.listarPermisosExcepcionales(filtros),
    placeholderData: keepPreviousData,
  })

export const usePermisoExcepcional = (id: number) =>
  useQuery({ queryKey: ['seguridad', 'permisos-excepcionales', id], queryFn: () => api.obtenerPermisoExcepcional(id) })

export const useUsuariosActivos = () =>
  useQuery({ queryKey: ['seguridad', 'usuarios', 'activos'], queryFn: api.listarUsuariosActivos })

export function useOtorgarPermisoExcepcional() {
  return useMutation({ mutationFn: api.otorgarPermisoExcepcional, onSuccess: useRecargar() })
}

export function useRevocarPermisoExcepcional() {
  return useMutation({
    mutationFn: ({ id, motivo }: { id: number; motivo: string }) => api.revocarPermisoExcepcional(id, motivo),
    onSuccess: useRecargar(),
  })
}
