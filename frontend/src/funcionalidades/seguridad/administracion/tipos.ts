import type { CodigoPermiso, TipoAmbito } from '../tipos'

export interface Paginado<T> {
  data: T[]
  meta: { current_page: number; last_page: number; total: number; per_page: number }
}

export interface Asignacion {
  id: number
  rol_id: number
  rol: string
  ambito_tipo: TipoAmbito
  ambito_id: number | null
  ambito_nombre: string
}

export interface UsuarioAdmin {
  id: number
  nombre: string
  usuario: string
  correo: string | null
  activo: boolean
  debe_cambiar_password: boolean
  bloqueado: boolean
  ultimo_acceso: string | null
  creado_en: string | null
  asignaciones: Asignacion[]
}

export interface DatosUsuario {
  nombre: string
  usuario: string
  correo: string
}

export interface PasswordEntregada {
  usuario: UsuarioAdmin
  password: string
}

export interface FiltrosUsuarios {
  buscar: string
  estado: 'todos' | 'activos' | 'inactivos'
  rol_id: number | null
  page: number
  por_pagina?: number
}

export interface Rol {
  id: number
  nombre: string
  descripcion: string | null
  es_sistema: boolean
  permisos_count?: number
  usuarios_count?: number
  permisos?: CodigoPermiso[]
}

export interface DatosRol {
  nombre: string
  descripcion: string
  permisos: CodigoPermiso[]
}

export interface Permiso {
  codigo: CodigoPermiso
  nombre: string
  modulo: string
}

export interface DatosAsignacion {
  rol_id: number
  ambito_tipo: TipoAmbito
  ambito_id: number | null
}

export interface OpcionAmbito {
  id: number
  nombre: string
}

export type EstadoPermisoExcepcional = 'programado' | 'vigente' | 'vencido' | 'revocado'

export interface PermisoExcepcional {
  id: number
  estado: EstadoPermisoExcepcional
  usuario: { id: number; nombre: string; usuario: string }
  permiso: { codigo: CodigoPermiso; nombre: string }
  ambito_tipo: TipoAmbito
  ambito_id: number | null
  ambito_nombre: string
  inicia_en: string
  finaliza_en: string
  motivo: string
  otorgado_por: string
  revocado_en: string | null
  revocado_por: string | null
  motivo_revocacion: string | null
}

export interface FiltrosPermisosExcepcionales {
  buscar: string
  estado: EstadoPermisoExcepcional | 'todos'
  usuario_id?: number
  page: number
}

export interface DatosPermisoExcepcional {
  usuario_id: number
  permiso: CodigoPermiso
  ambito_tipo: TipoAmbito
  ambito_id: number | null
  /** ISO 8601 (UTC) */
  inicia_en: string
  finaliza_en: string
  motivo: string
}
