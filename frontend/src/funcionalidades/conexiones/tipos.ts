import type { VlanCable, VlanPuerto } from '@/funcionalidades/vlans/tipos'
import type { FuncionPuerto } from './funcionPuerto'
import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'

export type Tramo = 'horizontal' | 'troncal' | 'parcheo'
export type Cara = 'unica' | 'frontal' | 'posterior'

export const TRAMOS: Record<Tramo, string> = { horizontal: 'Horizontal', troncal: 'Troncal', parcheo: 'Parcheo' }
export const CARAS: Record<Cara, string> = { unica: '', frontal: 'frontal', posterior: 'posterior' }

export interface ExtremoConexion {
  interfaz_id: number
  puerto: string
  cara: Cara
  dispositivo: { id: number; nombre: string; codigo_interno: string; estado: EstadoDispositivo; ambiente_id: number; ubicacion: string }
}

/** Conexión vista desde un dispositivo: «propio» es su extremo. */
export interface Conexion {
  id: number
  cable: { tipo_id: number; tipo: string; medio: string; categoria_id: number | null; categoria: string | null }
  tramo: Tramo | null
  etiqueta: string | null
  longitud_m: number | null
  es_cruzado: boolean
  inicio_en: string
  fin_en: string | null
  motivo_fin: string | null
  /** Faltan datos del cable (CU-09, 7a). */
  incompleta: boolean
  propio: ExtremoConexion
  otro: ExtremoConexion
  puede_gestionar: boolean
}

export interface PuertoDisponible {
  id: number
  nombre: string
  medio: string
  /** En un router: «wan» o «lan»; en los demás equipos, null. */
  funcion: FuncionPuerto
  /** Puerto de switch, router, firewall o AP al que se le asigna VLAN. */
  admite_vlan: boolean
  vlan: VlanPuerto | null
  tiene_caras: boolean
  caras_libres: Cara[]
  cara_propuesta: Cara | null
  disponible: boolean
  /** Por qué no se puede usar con este cable (RN-44). */
  motivo: string | null
  /** Cables vigentes del puerto (uno por cara) y hacia dónde van: «SW-01 · Gi0/2». */
  conexiones: { id: number; cara: Cara; hacia: string | null; color: string | null; vlan: VlanCable | null }[]
}

export interface DatosCable {
  categoria_cable_id: number | null
  tramo: Tramo | null
  etiqueta: string | null
  longitud_m: number | null
  es_cruzado: boolean
}

export interface DatosConectar {
  tipo_cable_id: number
  tramo: Tramo | null
  a: { interfaz_id: number; cara: Cara | null }
  b: { interfaz_id: number; cara: Cara | null }
  motivo?: string | null
}

/** «Gi0/1 (frontal)» */
export const textoPuerto = (e: { puerto: string; cara: Cara }) => (e.cara === 'unica' ? e.puerto : `${e.puerto} (${e.cara})`)
