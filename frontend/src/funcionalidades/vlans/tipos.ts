export interface Vlan {
  id: number
  numero: number
  nombre: string
  /** «#16a34a»: pinta los cables que la llevan. */
  color: string
}

export interface VlanRegistrada extends Vlan {
  dominio: { id: number; nombre: string }
  subredes_count: number
  puertos_count: number
  /** Routers que le dan red y redes Wi-Fi que la usan. */
  redes_count: number
  wifi_count: number
  /** Troncales que la tienen como nativa. */
  nativa_count: number
}

export interface Dominio {
  id: number
  nombre: string
  por_defecto: boolean
}

export type ModoPuerto = 'acceso' | 'troncal'

/** Configuración de un puerto: en acceso, una VLAN; en troncal, las permitidas y la nativa. */
export interface VlanPuerto {
  modo: ModoPuerto
  acceso: Vlan | null
  nativa: Vlan | null
  permitidas: Vlan[]
}

/** Lo que lleva un cable según los puertos en que termina su enlace. */
export interface VlanCable {
  modo: ModoPuerto
  vlans: Vlan[]
  /** Los dos extremos no coinciden. */
  conflicto: boolean
}

export interface DatosVlan {
  dominio_direccionamiento_id?: number
  numero: number
  nombre: string
  color: string
}

export interface DatosVlanPuerto {
  modo_puerto: ModoPuerto | null
  vlan_acceso_id?: number | null
  vlan_nativa_id?: number | null
  vlans?: number[]
}

export const nombreVlan = (v: Vlan) => `VLAN ${v.numero} ${v.nombre}`

/** «VLAN 30 UTIC» o «Troncal: 20, 30». */
export const textoVlanPuerto = (v: VlanPuerto) =>
  v.modo === 'acceso' ? (v.acceso ? nombreVlan(v.acceso) : 'Acceso') : `Troncal: ${v.permitidas.map((p) => p.numero).join(', ')}`

export const textoVlanCable = (v: VlanCable) => {
  const numeros = v.vlans.map((x) => x.numero).join(', ')
  if (v.conflicto) return `VLAN distinta en cada extremo (${numeros})`
  return v.modo === 'acceso' ? nombreVlan(v.vlans[0]) : `Troncal: VLAN ${numeros}`
}

/** Pasar el equipo a una VLAN (null: sin VLAN) o arreglar el camino de la que ya tiene. */
export type PedidoVlan = { vlanId: number | null } | { reparar: true }

export interface PlanVlan {
  cambios: { equipo: string; detalle: string }[]
  avisos: string[]
}

export interface DatosRedVlan {
  ip_lan: string
  prefijo_lan: number
  dhcp_activo: boolean
  dhcp_inicio: string | null
  dhcp_fin: string | null
  dns: string | null
}

/** Red de una VLAN en un router. */
export interface RedVlan extends DatosRedVlan {
  vlan: Vlan
}

export interface DetalleVlan {
  redes: { router: string; red: string; puerta_enlace: string; dhcp: string | null }[]
  equipos: { id: number; nombre: string; ip: string | null; origen: string; ubicacion: string }[]
}
