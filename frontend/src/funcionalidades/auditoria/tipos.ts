export type Modulo = 'dispositivos' | 'conexiones' | 'red' | 'infraestructura' | 'organizacion' | 'catalogo' | 'seguridad'

/** Cambios de datos, o ingresos y exportaciones. */
export type Grupo = 'cambios' | 'accesos'

export interface FiltrosAuditoria {
  buscar: string
  usuario_id: number | null
  evento: string | null
  modulo: Modulo | null
  /** "2026-12-18" */
  desde: string | null
  hasta: string | null
  page: number
}

export interface Registro {
  id: number
  ocurrido_en: string
  evento: string
  /** «Modificó» */
  accion: string
  /** Null: exportaciones e importaciones. */
  modulo: Modulo | null
  /** «Dispositivo», «Cable»… */
  tipo: string
  elemento: string
  /** Lo principal del cambio: «Estado: En uso → Averiado». */
  resumen: string | null
  /** Null: lo hizo el sistema o alguien sin sesión. */
  usuario: string | null
  /** Solo si el equipo sigue en el inventario. */
  dispositivo_id: number | null
}

export interface DetalleRegistro extends Registro {
  cambios: { campo: string; antes: string | null; despues: string | null }[]
  /** Solo para quien audita toda la institución. */
  origen: { ip: string | null; navegador: string | null } | null
}

export interface OpcionesAuditoria {
  /** Quien audita un solo ámbito no ve ingresos ni exportaciones. */
  ve_accesos: boolean
  acciones: { id: string; nombre: string }[]
  modulos: { id: Modulo; nombre: string }[]
  usuarios: { id: number; nombre: string }[]
}
