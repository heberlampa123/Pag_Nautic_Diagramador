import type { Vlan } from '@/funcionalidades/vlans/tipos'

/** De dónde sale una IP ocupada. */
export type OrigenDireccion = 'router' | 'dhcp' | 'estatica' | 'fabrica' | 'reservada'

/** Sin id si está fuera del ámbito de quien consulta. */
export interface EquipoRed {
  id: number | null
  nombre: string
}

/** Red del plan, comparada con lo que hay en los diagramas. */
export interface RedPlan {
  id: number
  dominio_direccionamiento_id: number
  red: string
  mascara: string
  puerta_enlace: string | null
  descripcion: string | null
  vlan: Vlan | null
  routers: EquipoRed[]
  rangos_dhcp: { desde: string; hasta: string }[]
  uso: { total: number; anotadas: number; simuladas: number; reservadas: number; libres: number }
  propuesta: PropuestaRed | null
  /** En qué no coinciden los routers con el plan. */
  avisos: string[]
}

/** Valores listos para la red de un router. */
export interface PropuestaRed {
  ip_lan: string
  prefijo_lan: number
  dhcp_inicio: string
  dhcp_fin: string
}

/** Red de un router que no está en el plan. */
export interface RedSinPlan {
  red: string
  puerta_enlace: string
  router: EquipoRed
  vlan: Vlan | null
}

export interface PlanRedes {
  redes: RedPlan[]
  sin_plan: RedSinPlan[]
}

export interface DireccionRed {
  ip: string
  origen: OrigenDireccion
  equipo: EquipoRed | null
  motivo: string | null
  reserva_id: number | null
}

export interface TramoLibre {
  desde: string
  hasta: string
  cantidad: number
  /** El DHCP puede entregarlas a cualquier equipo. */
  dhcp: boolean
}

export interface DetalleRed extends RedPlan {
  direcciones: DireccionRed[]
  tramos_libres: TramoLibre[]
}

export interface DatosRed {
  dominio_direccionamiento_id?: number
  red: string
  puerta_enlace: string | null
  vlan_id: number | null
  descripcion: string | null
}

/** Router donde se puede poner una red. */
export interface RouterDestino {
  id: number
  nombre: string
  /** La red que tiene ahora en ese lugar: la local o la de la VLAN. */
  actual: string | null
  /** Los que reciben su IP de la red actual. */
  equipos: number
  ya_la_usa: boolean
  /** Con red local: sin ella no admite redes de VLAN. */
  configurado: boolean
}

/** IP libres en la red de un equipo. */
export interface IpLibres {
  red: string
  prefijo: number
  puerta_enlace: string
  libres: string[]
}
