export interface Unidad {
  id: number
  nombre: string
  codigo: string | null
  activo: boolean
  padre_id: number | null
  subunidades_count?: number
  custodios_count?: number
  ambientes_count?: number
}

/** Unidad ubicada en el árbol: profundidad y nombre completo ("Rectorado / UTIC"). */
export interface UnidadEnArbol extends Unidad {
  profundidad: number
  ruta: string
}

export interface DatosUnidad {
  nombre: string
  codigo: string | null
  padre_id: number | null
}

export interface Custodio {
  id: number
  nombre_completo: string
  cargo: string | null
  activo: boolean
  /** Equipos a su cargo, sin los dados de baja. */
  equipos_count?: number
  unidad: { id: number; nombre: string; activo: boolean }
}

/** Ambiente a cargo de una unidad. `lugar`: «Piso 1 · Torre A · Sede». */
export interface AmbienteUnidad {
  id: number
  nombre: string
  piso_id: number
  lugar: string
}

export interface DatosCustodio {
  unidad_organizacional_id: number
  nombre_completo: string
  cargo: string | null
}

export type Estado = 'todos' | 'activos' | 'inactivos'

export interface FiltrosCustodios {
  buscar: string
  unidad_id: number | null
  /** Solo los de unidades con ambientes en ese edificio. */
  edificio_id?: number
  estado: Estado
  page: number
  por_pagina?: number
}
