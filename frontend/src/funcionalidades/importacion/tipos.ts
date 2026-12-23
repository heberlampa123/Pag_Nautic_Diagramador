export type EstadoFila = 'nuevo' | 'existente' | 'conflicto' | 'error'
export type Decision = 'actualizar' | 'omitir'

interface Fila {
  fila: number
  estado: EstadoFila
  mensajes: string[]
  /** Solo con error: qué corregir y en qué columna. */
  correcciones?: { campo: string; columna: string; texto: string }[]
}

export interface FilaLugar extends Fila {
  lugar: { nombre: string | null; dentro_de: string }
}

export interface FilaEquipo extends Fila {
  /** Como vino en el archivo. */
  equipo: Record<'nombre' | 'tipo' | 'modelo' | 'codigo_patrimonial' | 'ubicacion' | 'icono', string | null>
  /** El que ya estaba registrado o, al terminar, el que se registró. */
  dispositivo?: { id: number; codigo_interno: string; nombre: string; ubicacion?: string | null } | null
  /** Solo si ya estaba registrado. */
  decision?: Decision
  cambios?: { columna: string; antes: string | null; despues: string }[]
}

export interface Revision {
  token?: string
  estructura: FilaLugar[]
  dispositivos: FilaEquipo[]
  resumen: {
    lugares_nuevos: number
    lugares_existentes: number
    dispositivos_nuevos: number
    por_ubicar: number
    conflictos: number
    actualizados: number
    errores: number
  }
}
