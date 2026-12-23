/** Respuesta de la API: solo datos, sin coordenadas de pantalla (la geometría la arma escena.ts). */

export interface EdificioLista {
  id: number
  nombre: string
  sede_id: number
  sede: string
  pisos_count: number
}

export interface ResumenAmbiente {
  equipos: number
  routers: number
  switches: number
  aps: number
  pasivos: number
  finales: number
  racks: number
  /** Averiados o en mantenimiento (RN-45). */
  alertas: number
  puertos_libres: number
}

export interface AmbienteMapa {
  id: number
  nombre: string
  codigo: string | null
  tipo: string
  es_area_comun: boolean
  /** Ambiente técnico principal del edificio («rack principal»). */
  es_principal: boolean
  /** Fuera del ámbito de quien consulta: sin resumen (RN-27). */
  visible: boolean
  resumen: ResumenAmbiente | null
}

export interface PisoMapa {
  id: number
  nombre: string
  nivel: number
  ambientes: AmbienteMapa[]
}

/** Cables vigentes entre dos ambientes del edificio, agrupados por medio. */
export interface Troncal {
  id: string
  a: number
  b: number
  medio: string
  cables: number
}

export interface EnlaceExterno {
  ambiente_id: number
  destino: { ambiente_id: number; edificio_id: number; nombre: string }
  medio: string
  cables: number
}

export interface MapaEdificio {
  edificio: { id: number; nombre: string; sede: { id: number; nombre: string } }
  /** Del nivel más bajo al más alto. */
  pisos: PisoMapa[]
  troncales: Troncal[]
  externos: EnlaceExterno[]
  totales: { pisos: number; ambientes: number; equipos: number; troncales: number; puertos_libres: number }
  puede_gestionar: boolean
}

export interface EquipoRack {
  id: number
  nombre: string
  tipo: string
  icono: string
  /** Patch panel u ODF: no se dibuja. */
  es_pasivo: boolean
  posicion: number | null
  unidades: number | null
}

export interface RackVertical {
  id: number
  nombre: string
  capacidad_u: number | null
  ambiente: { id: number; nombre: string; es_principal: boolean }
  /** Fuera del ámbito de quien consulta: sin sus equipos (RN-27). */
  visible: boolean
  equipos: EquipoRack[]
}

/** Cables entre dos racks del edificio, por tipo de cable. */
export interface EnlaceVertical {
  id: string
  a: number
  b: number
  tipo: string
  medio: string
  cables: number
  detalle: { a: string; b: string; equipo_a: number; equipo_b: number }[]
}

/** Equipos de un rack (o sueltos en un ambiente) con puertos libres para un cable. */
export interface GrupoDestino {
  id: string
  rack: string | null
  ambiente: string
  equipos: { id: number; nombre: string; codigo_interno: string; icono: string; estado: string; puertos_libres: number }[]
}

/** A qué equipos de un piso puede llegar un cable. */
export interface DestinosPiso {
  id: number
  nombre: string
  nivel: number
  puertos_libres: number
  grupos: GrupoDestino[]
}

/** Cableado vertical (backbone): racks de cada piso y cables entre ellos; sin coordenadas. */
export interface CableadoVertical {
  edificio: { id: number; nombre: string }
  pisos: { id: number; nombre: string; nivel: number; racks: RackVertical[] }[]
  enlaces: EnlaceVertical[]
  externos: { rack: number; destino: { edificio_id: number; nombre: string }; tipo: string; medio: string; cables: number }[]
}
