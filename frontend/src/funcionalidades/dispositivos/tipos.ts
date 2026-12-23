import type { Atributo, Medio } from '@/funcionalidades/catalogo/tipos'

export type EstadoDispositivo = 'en_almacen' | 'en_uso' | 'en_mantenimiento' | 'averiado' | 'dado_de_baja'

export const ESTADOS: Record<EstadoDispositivo, string> = {
  en_almacen: 'En almacén',
  en_uso: 'En uso',
  en_mantenimiento: 'En mantenimiento',
  averiado: 'Averiado',
  dado_de_baja: 'Dado de baja',
}

export type ValorAtributo = string | number | boolean | null

export interface AtributoConValor extends Atributo {
  valor: ValorAtributo
}

export interface Interfaz {
  id: number
  nombre: string
  medio: Medio
  posicion: number
  tiene_caras: boolean
  transceptor: string | null
  admite_transceptor: boolean
  direccion_mac: string | null
  admite_mac: boolean
  habilitada: boolean
}

/** Dónde está montado (RF-12). */
export interface Montaje {
  rack: { id: number; nombre: string }
  posicion: number
  unidades: number
  /** "U10" o "U10–U11" */
  texto: string
}

export interface EquipoMontado {
  id: number
  nombre: string
  codigo_interno: string
  icono: string
  estado: EstadoDispositivo
  posicion: number
  unidades: number
}

/** Fila de la lista (DispositivoRecurso del backend). */
export interface Dispositivo {
  id: number
  codigo_interno: string
  codigo_patrimonial: string | null
  pendiente_codigo: boolean
  nombre: string
  tipo: { id: number; nombre: string; icono: string; es_pasivo: boolean; es_rack: boolean }
  marca: { id: number; nombre: string }
  modelo: { id: number; nombre: string; estado_revision: 'aprobado' | 'por_revisar'; unidades_rack: number | null }
  numero_serie: string | null
  direccion_mac: string | null
  estado: EstadoDispositivo
  /** Null: por ubicar (se ubica arrastrándolo a un ambiente en el diagramador). */
  ubicacion: { ambiente_id: number; piso_id: number; edificio_id: number; nombre: string } | null
  /** Solo llega a quien gestiona o asigna custodios. */
  custodio?: { id: number; nombre_completo: string; activo: boolean } | null
  nombre_stack: string | null
  montaje: Montaje | null
  /** Solo racks y gabinetes. */
  capacidad_rack_u: number | null
}

export interface FichaDispositivo extends Dispositivo {
  fecha_adquisicion: string | null
  proveedor: string | null
  garantia_hasta: string | null
  version: number
  puede_editar: boolean
  /** Cambiar ubicación, estado o custodio y registrar mantenimientos. */
  puede_operar: boolean
  puede_adjuntar: boolean
  puede_quitar: boolean
  /** Conectar o desconectar sus cables (RN-18). */
  puede_conectar: boolean
  /** Estados a los que puede pasar (RN-33). */
  estados_siguientes: EstadoDispositivo[]
  referencia_baja: string | null
  atributos: AtributoConValor[]
  interfaces: Interfaz[]
  /** Solo racks y gabinetes: lo que no está ocupado está libre (RF-06). */
  ocupacion?: { u_libres: number; equipos: EquipoMontado[] }
}

export interface Adjunto {
  id: number
  nombre: string
  tipo_mime: string
  tamano_bytes: number
  subido_en: string
}

export interface Mantenimiento {
  id: number
  tipo: 'preventivo' | 'correctivo'
  tipo_ejecutor: 'interno' | 'externo'
  proveedor: string | null
  fecha_inicio: string
  fecha_fin: string | null
  descripcion: string
  resultado: string | null
  responsable: string | null
  adjuntos: Adjunto[]
}

export type DatosMantenimiento = Omit<Mantenimiento, 'id' | 'responsable' | 'adjuntos'>

export type TipoEvento =
  | 'alta'
  | 'cambio_ubicacion'
  | 'cambio_estado'
  | 'cambio_custodio'
  | 'mantenimiento'
  | 'reemplazo'
  | 'conexion'
  | 'desconexion'
  | 'fusion_modelo'

export interface Evento {
  id: number
  tipo_evento: TipoEvento
  /** En una frase: «Estado: de «En uso» a «Averiado»». */
  descripcion: string
  ocurrido_en: string
  realizado_por: string | null
  motivo: string | null
}

/** Datos que se registran y se editan por igual. */
export interface DatosPropios {
  nombre: string
  codigo_patrimonial: string | null
  numero_serie: string | null
  direccion_mac: string | null
  nombre_stack: string | null
  fecha_adquisicion: string | null
  proveedor: string | null
  garantia_hasta: string | null
  atributos: Record<string, ValorAtributo>
  /** Solo racks y gabinetes. */
  capacidad_rack_u: number | null
}

/** Rack, posición U inferior y altura (si el modelo no la tiene). Sin rack: no montado. */
export interface DatosMontaje {
  rack_id: number | null
  posicion_rack_u: number | null
  unidades_rack: number | null
}

export interface DatosAlta extends DatosPropios, DatosMontaje {
  modelo_dispositivo_id: number | null
  ambiente_id: number | null
  estado: EstadoDispositivo
  custodio_id: number | null
}

/** Alta sin ubicación («por ubicar»): ambiente, nombre, estado y montaje se asignan al soltarlo en el diagramador. */
export type DatosAltaPorUbicar = Omit<DatosAlta, 'ambiente_id' | 'nombre' | 'estado' | keyof DatosMontaje> & {
  ambiente_id: null
  nombre: null
  estado: null
} & { [K in keyof DatosMontaje]: null }

export interface FiltrosDispositivos {
  buscar: string
  tipo_id: number | null
  estado: EstadoDispositivo | null
  pendientes: boolean
  page: number
  ambiente_id?: number | null
  es_rack?: boolean
  /** Sin los dados de baja. */
  vigentes?: boolean
  /** Solo los registrados sin ubicación. */
  por_ubicar?: boolean
  /** Solo los que ya tienen ambiente. */
  ubicados?: boolean
  por_pagina?: number
  marca_id?: number | null
  modelo_id?: number | null
  categoria_id?: number | null
  sin_custodio?: boolean
  sede_id?: number | null
  edificio_id?: number | null
  piso_id?: number | null
  custodio_id?: number | null
  garantia?: 'vigente' | 'vencida' | 'sin_dato' | null
  montaje?: 'en_rack' | 'sin_rack' | null
}
