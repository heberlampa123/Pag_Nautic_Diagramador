export type TipoAmbito = 'institucion' | 'sede' | 'edificio' | 'piso' | 'ambiente'

export interface AsignacionRol {
  rol: string
  ambito_tipo: TipoAmbito
  ambito_id: number | null
}

/** Código de permiso del catálogo (PermisosSeeder del backend). */
export type CodigoPermiso =
  | 'seguridad.gestionar'
  | 'catalogo.gestionar'
  | 'modelos.crear'
  | 'modelos.validar'
  | 'organizacion.gestionar'
  | 'infraestructura.gestionar'
  | 'planos.gestionar'
  | 'dispositivos.gestionar'
  | 'dispositivos.reemplazar'
  | 'dispositivos.operar'
  | 'importacion.ejecutar'
  | 'conexiones.gestionar'
  | 'direccionamiento.gestionar'
  | 'consultas.ver'
  | 'consultas.institucion'
  | 'auditoria.ver'

/** Usuario con sesión iniciada (UsuarioActualRecurso del backend). */
export interface UsuarioActual {
  id: number
  nombre: string
  usuario: string
  correo: string | null
  debe_cambiar_password: boolean
  ultimo_acceso: string | null
  roles: AsignacionRol[]
  permisos: CodigoPermiso[]
}

export interface DatosInicioSesion {
  usuario: string
  password: string
}

export interface DatosCambioPassword {
  password_actual: string
  password: string
  password_confirmation: string
}
