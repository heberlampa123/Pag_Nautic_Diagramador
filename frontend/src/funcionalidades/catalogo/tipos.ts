export interface Categoria {
  id: number
  nombre: string
  tipos_count?: number
}

export type TipoDato = 'texto' | 'numero' | 'entero' | 'booleano' | 'fecha' | 'lista'

export const TIPOS_DATO: Record<TipoDato, string> = {
  texto: 'Texto',
  entero: 'Número entero',
  numero: 'Número decimal',
  booleano: 'Sí / No',
  fecha: 'Fecha',
  lista: 'Lista de opciones',
}

export interface Atributo {
  id: number
  clave: string
  etiqueta: string
  tipo_dato: TipoDato
  obligatorio: boolean
  opciones: string[] | null
}

export interface TipoDispositivo {
  id: number
  nombre: string
  icono: string
  es_pasivo: boolean
  es_rack: boolean
  prefijo_nombre: string | null
  categoria: { id: number; nombre: string }
  atributos_count?: number
  modelos_count?: number
  atributos?: Atributo[]
}

export const claseDeTipo = (t: TipoDispositivo) => (t.es_rack ? 'Rack o gabinete' : t.es_pasivo ? 'Elemento pasivo' : 'Equipo')

export interface DatosAtributo {
  id?: number
  etiqueta: string
  tipo_dato: TipoDato
  obligatorio: boolean
  opciones: string[] | null
}

export interface DatosTipo {
  categoria_dispositivo_id: number | null
  nombre: string
  icono: string | null
  es_pasivo: boolean
  es_rack: boolean
  prefijo_nombre: string | null
  atributos: DatosAtributo[]
}

export type MedioCable = 'cobre' | 'fibra' | 'consola'

export const MEDIOS_CABLE: Record<MedioCable, string> = { cobre: 'Cobre', fibra: 'Fibra', consola: 'Consola' }

export interface CategoriaCable {
  id: number
  nombre: string
  conexiones_count?: number | null
}

export interface TipoCable {
  id: number
  nombre: string
  medio: MedioCable
  categorias: CategoriaCable[]
  conexiones_count?: number
}

export interface DatosTipoCable {
  nombre: string
  medio: MedioCable
  categorias: { id?: number; nombre: string }[]
}

export interface Marca {
  id: number
  nombre: string
  modelos_count?: number
}

export type Medio = 'cobre' | 'fibra' | 'inalambrico' | 'consola'

export const MEDIOS_PUERTO: Record<Medio, string> = { cobre: 'Cobre', fibra: 'Fibra', inalambrico: 'Inalámbrico', consola: 'Consola' }

export interface Puerto {
  id: number
  nombre: string
  posicion: number
  medio: Medio
  tiene_caras: boolean
}

export interface ModeloDispositivo {
  id: number
  nombre: string
  unidades_rack: number | null
  estado_revision: 'aprobado' | 'por_revisar'
  tipo: { id: number; nombre: string; icono: string }
  marca: { id: number; nombre: string }
  puertos_count?: number
  puertos?: Puerto[]
  dispositivos_count?: number
  creado_por?: string | null
}

export interface DatosModelo {
  tipo_dispositivo_id: number | null
  fabricante_id: number | null
  nombre: string
  unidades_rack: number | null
  puertos: { nombre: string; medio: Medio }[]
}

export interface FiltrosModelos {
  buscar: string
  marca_id: number | null
  tipo_id: number | null
  page: number
  por_pagina?: number
  /** Solo los modelos por revisar (RF-50). */
  por_revisar?: boolean
}

export type ObjetivoNombre = 'dispositivo' | 'punto_red' | 'rack' | 'cable'

export interface Convencion {
  objetivo: ObjetivoNombre
  patron: string
  variables: string[]
}

export interface VariableNombre {
  nombre: string
  descripcion: string
  ejemplo: string
}

export interface Nomenclatura {
  data: Convencion[]
  variables: VariableNombre[]
}
