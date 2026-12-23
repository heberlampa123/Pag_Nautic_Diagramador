export type Nivel = 'sede' | 'edificio' | 'piso' | 'ambiente'

export interface PasoRuta {
  nivel: Nivel
  id: number
  nombre: string
}

export interface TipoAmbiente {
  id: number
  nombre: string
  es_tecnico: boolean
}

/** Sede, edificio, piso o ambiente (LugarRecurso del backend). */
export interface Lugar {
  id: number
  nivel: Nivel
  nombre: string
  codigo: string | null
  dado_de_baja: boolean
  dado_de_baja_en: string | null
  puede_gestionar: boolean
  hijos_count?: number
  direccion?: string | null
  nivel_piso?: number
  tipo?: TipoAmbiente
  es_area_comun?: boolean
  /** ¿Puede registrar dispositivos en este ambiente? */
  puede_registrar?: boolean
  es_tecnico_principal?: boolean
  /** Unidad responsable del ambiente (RF-42). */
  unidad?: { id: number; nombre: string; activo: boolean } | null
  ruta?: PasoRuta[]
}

export interface DatosLugar {
  nombre: string
  codigo?: string | null
  direccion?: string | null
  nivel?: number
  tipo_ambiente_id?: number
  es_tecnico_principal?: boolean
  unidad_organizacional_id?: number | null
}

/** Nivel superior donde se lista o crea (sin padre: las sedes). */
export type Padre = { nivel: Exclude<Nivel, 'ambiente'>; id: number } | null

export const NIVELES: Record<Nivel, { singular: string; plural: string; ruta: string; hijo: Nivel | null; genero: 'o' | 'a' }> = {
  sede: { singular: 'sede', plural: 'Sedes', ruta: 'sedes', hijo: 'edificio', genero: 'a' },
  edificio: { singular: 'edificio', plural: 'Edificios', ruta: 'edificios', hijo: 'piso', genero: 'o' },
  piso: { singular: 'piso', plural: 'Pisos', ruta: 'pisos', hijo: 'ambiente', genero: 'o' },
  ambiente: { singular: 'ambiente', plural: 'Ambientes', ruta: 'ambientes', hijo: null, genero: 'o' },
}
