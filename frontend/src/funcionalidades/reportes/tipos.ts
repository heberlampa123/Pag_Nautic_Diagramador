import type { OrigenDireccion } from '@/funcionalidades/redes/tipos'
import type { Lugar } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import type { Paginado } from '@/funcionalidades/seguridad/administracion/tipos'
import type { EstadoDispositivo, TipoEvento } from '@/funcionalidades/dispositivos/tipos'

export type NombreReporte = 'inventario' | 'puertos' | 'redes' | 'movimientos' | 'garantias'

export interface FiltrosReporte extends Lugar {
  buscar: string
  page?: number
}

export type Agrupacion = 'categoria' | 'tipo' | 'marca' | 'sede' | 'edificio' | 'piso' | 'ambiente' | 'custodio'
export type Estados = Partial<Record<EstadoDispositivo, number>>

export interface FiltrosInventario extends FiltrosReporte {
  agrupar: Agrupacion
  categoria_id: number | null
  estado: EstadoDispositivo | null
}

/** Sin id: los que no tienen ubicación o custodio. */
export interface Grupo {
  id: number | null
  nombre: string
  detalle: string | null
  icono: string | null
  total: number
  estados: Estados
}

export interface ReporteInventario {
  data: Grupo[]
  resumen: { total: number; estados: Estados }
}

export interface CuentaPuertos {
  total: number
  ocupados: number
  libres: number
  inhabilitados: number
}

interface EquipoReporte {
  id: number
  nombre: string
  tipo: { nombre: string; icono: string }
  lugar: string | null
}

export type ReportePuertos = Paginado<EquipoReporte & CuentaPuertos> & { resumen: CuentaPuertos }

export interface RedUsada {
  id: string
  red: string
  puerta_enlace: string
  router: { id: number; nombre: string }
  vlan: { numero: number; nombre: string; color: string | null } | null
  dhcp: { inicio: string; fin: string } | null
  capacidad: number
  usadas: number
  /** Las reservadas no tienen equipo, sino motivo. */
  direcciones: { ip: string; origen: OrigenDireccion; dispositivo: { id: number; nombre: string } | null; motivo?: string }[]
}

export interface ReporteRedes {
  data: RedUsada[]
  resumen: { redes: number; capacidad: number; usadas: number }
}

export interface MovimientoReporte {
  id: number
  tipo_evento: TipoEvento
  tipo: string
  ocurrido_en: string
  descripcion: string
  motivo: string | null
  realizado_por: string | null
  dispositivo: { id: number; nombre: string; icono: string }
}

export type ReporteMovimientos = Paginado<MovimientoReporte> & { resumen: { total: number; tipos: Partial<Record<TipoEvento, number>> } }

export type Plazo = 'en_30' | 'en_60' | 'en_90' | 'vencidas' | 'sin_dato'

export interface GarantiaReporte extends EquipoReporte {
  marca: string
  modelo: string
  proveedor: string | null
  garantia_hasta: string | null
  /** Días que faltan; negativos si ya venció. */
  dias: number | null
}

/** `plazo`: el grupo que se muestra; sin elegir, el más urgente con equipos. */
export type ReporteGarantias = Paginado<GarantiaReporte> & { plazo: Plazo; resumen: Record<Plazo, number> }
