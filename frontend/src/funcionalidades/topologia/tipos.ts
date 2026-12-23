import type { FuncionPuerto } from '@/funcionalidades/conexiones/funcionPuerto'
import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'
import type { Cara, Tramo } from '@/funcionalidades/conexiones/tipos'
import type { RedVlan, Vlan, VlanCable } from '@/funcionalidades/vlans/tipos'

/** Puerto físico con su ocupación; en pasivos, por cara. */
export interface PuertoTopologia {
  id: number
  nombre: string
  medio: string
  habilitada: boolean
  tiene_caras: boolean
  caras_ocupadas: Cara[]
}

export interface NodoTopologia {
  id: number
  nombre: string
  codigo_interno: string | null
  ip?: string | null
  ip_origen?: OrigenIp | null
  /** VLAN en la que está: la del puerto del switch o la de su Wi-Fi. */
  vlan?: Vlan | null
  estado: EstadoDispositivo
  tipo: { nombre: string; icono: string; es_pasivo: boolean }
  /** 0 núcleo, 1 distribución, 2 pasivos, 3 finales (análisis 10.1). */
  nivel: number
  /** De otro ambiente: se dibuja atenuado. */
  externo: boolean
  /** Fuera del ámbito de quien consulta: sin datos (RN-27). */
  visible: boolean
  ambiente_id: number
  /** Rack donde está montado (en el plano se dibuja junto a él). */
  rack_id?: number | null
  ubicacion: string | null
  /** Vacío si está fuera del ámbito de quien consulta. */
  puertos: PuertoTopologia[]
}

export interface ExtremoCable {
  dispositivo_id: number
  interfaz_id: number
  puerto: string
  cara: Cara
}

export interface CableTopologia {
  id: number
  a: ExtremoCable
  b: ExtremoCable
  tipo: string
  medio: string
  categoria: string | null
  tramo: Tramo | null
  etiqueta: string | null
  longitud_m: number | null
  incompleta: boolean
  /** Color real anotado; sin él, el de su tipo. */
  color: string | null
  /** VLAN según los puertos en que termina el enlace. */
  vlan: VlanCable | null
}

/** Forma de los cables puesta a mano: id del enlace dibujado → puntos de quiebre. */
export type Trazos = Record<string, { x: number; y: number }[]>

/** Topología de todo un piso: los equipos se dibujan donde están en el plano. */
export interface DiagramaPiso {
  piso: { id: number; nombre: string; edificio_id: number }
  ambientes: { id: number; nombre: string }[]
  puede_conectar: boolean
  nodos: NodoTopologia[]
  cables: CableTopologia[]
  referencias_ap: { ap_id: number; switch_id: number }[]
  inalambricos: EnlaceInalambrico[]
  trazos: Trazos
  /** Doblar los cables de la vista del piso (quien mueve equipos en el piso). */
  puede_moldear: boolean
}

export type Posiciones = Record<number, { x: number; y: number }>

/** Un elemento de la cadena con el puerto por el que entra y por el que sale (RF-21). */
export interface ElementoRecorrido {
  dispositivo: {
    id: number
    nombre: string
    estado: EstadoDispositivo
    tipo: { nombre: string; icono: string; es_pasivo: boolean }
    ambiente_id: number
    ubicacion: string | null
    visible: boolean
  }
  entrada: { puerto: string; cara: Cara } | null
  salida: { puerto: string; cara: Cara } | null
}

export interface Recorrido {
  conexion_id: number
  elementos: ElementoRecorrido[]
  cables: {
    id: number
    tipo: string
    medio: string
    categoria: string | null
    tramo: Tramo | null
    etiqueta: string | null
    longitud_m: number | null
  }[]
  /** Nula si a algún cable le falta la longitud. */
  longitud_total_m: number | null
  /** Termina en equipos activos en ambos lados. */
  completo: boolean
}

/** Equipo del diagrama lógico del ambiente (RF-25). */
export interface NodoLogico {
  id: number
  nombre: string
  estado: EstadoDispositivo
  tipo: { nombre: string; icono: string }
  externo: boolean
  visible: boolean
  ubicacion: string | null
  ip: string | null
  ip_origen: OrigenIp | null
  x: number | null
  y: number | null
  /** Traído de otro ambiente o piso desde la barra. */
  agregado: boolean
}

export interface DiagramaLogico {
  ambiente: { id: number; nombre: string; piso_id: number; edificio_id: number }
  version: number
  nodos: NodoLogico[]
  /** Enlaces del modo lógico, documentados aparte del cableado. */
  enlaces_logicos: EnlaceLogicoDiagrama[]
  inalambricos: EnlaceInalambrico[]
  /** Equipos de otros ambientes o pisos traídos al diagrama. */
  agregados: number[]
  puede_editar: boolean
}

export interface EnlaceLogicoDiagrama {
  id: number
  a: number
  b: number
  puerto_a: string
  puerto_b: string
  tipo_cable: { id: number; nombre: string; medio: string }
  conexion_id: number | null
  descripcion: string | null
}

export interface ExtremoEnlaceLogico {
  dispositivo_id: number
  dispositivo: string
  interfaz_id: number
  puerto: string
}

export interface EnlaceLogico {
  id: number
  a: ExtremoEnlaceLogico
  b: ExtremoEnlaceLogico
  tipo_cable: { id: number; nombre: string; medio: string }
  /** Conexión física que une los mismos dos puertos, si existe. */
  conexion_id: number | null
  descripcion: string | null
  creado: string | null
}

export interface PuertoLogico {
  id: number
  nombre: string
  clase: 'fisica' | 'logica'
  medio: string
  funcion: FuncionPuerto
  disponible: boolean
  motivo: string | null
  enlace_id: number | null
}

/** Cliente conectado por Wi-Fi: línea punteada al router o AP, sin puertos. */
export interface EnlaceInalambrico {
  id: number
  ap_id: number
  cliente_id: number
  ssid: string
  /** Interfaz inalámbrica del cliente. */
  interfaz: string
}

export type SeguridadWifi = 'abierta' | 'wpa2' | 'wpa3'
export type BandaWifi = '2.4' | '5'

export interface RedWifi {
  id: number
  emisor: { id: number; nombre: string }
  ssid: string
  seguridad: SeguridadWifi
  tiene_clave: boolean
  banda: BandaWifi
  canal: number | null
  vlan: { id: number; numero: number; nombre: string } | null
  activa: boolean
  clientes: number
}

/** Panel Wi-Fi de un equipo: sus redes si es router o AP; su conexión y las redes de su piso si es cliente. */
export interface EstadoWifi {
  emisor: boolean
  cliente: boolean
  redes: RedWifi[]
  conexion: { red: RedWifi; interfaz: string; en_alcance: boolean; desde: string | null } | null
  disponibles: RedWifi[]
  puede_configurar: boolean
}

export interface DatosRedWifi {
  ssid: string
  seguridad: SeguridadWifi
  /** Vacía al editar: se conserva la guardada. */
  clave: string | null
  banda: BandaWifi
  canal: number | null
  /** VLAN de sus clientes; sin ella, la red del emisor. */
  vlan_id: number | null
  activa: boolean
}

/** De dónde sale la IP que el equipo tiene ahora. */
export type OrigenIp = 'dhcp' | 'estatica' | 'apipa' | 'fabrica' | 'sin_conexion' | 'sin_ip' | 'no_administrable'

export interface ConfiguracionRouter {
  configurado: boolean
  interfaces: { id: number; nombre: string }[]
  interfaz_wan_id: number | null
  ip_lan: string | null
  prefijo_lan: number | null
  dhcp_activo: boolean
  dhcp_inicio: string | null
  dhcp_fin: string | null
  dns: string | null
  salida_internet: boolean
  /** Red IPv6 que anuncia a sus equipos (siempre /64) y la dirección que toma el router. */
  red_ipv6: string | null
  ipv6_lan: string | null
  /** Valores listos para activar el DHCP con un clic (solo si aún no está configurado). */
  sugerencia: DatosRouter | null
  redes_vlan: RedVlan[]
  concesiones: { dispositivo_id: number; dispositivo: string; ip: string }[]
}

/** IP de un equipo calculada según lo cableado: DHCP del router, estática, APIPA o de fábrica. */
export interface EstadoIp {
  clase: 'router' | 'puente' | 'cliente'
  instalado: boolean
  conectado: boolean
  modo: 'dhcp' | 'estatica'
  ip: string | null
  prefijo: number | null
  mascara: string | null
  puerta_enlace: string | null
  dns: string | null
  origen: OrigenIp
  servidor: { id: number; nombre: string } | null
  internet: boolean
  vlan: Vlan | null
  /** La VLAN no llega a un router o no tiene red en él: se puede arreglar desde el equipo. */
  vlan_cortada: boolean
  por_wifi: boolean
  /** Puerto de switch, AP o router al que llega su cable. */
  conectado_a: { equipo: string; tipo: string; puerto: string } | null
  alertas: string[]
  configuracion: DatosIp
  /** MAC con la que sale a la red: la del puerto conectado o la base del equipo. Sin MAC, «mac_puerto» dice cuál falta. */
  mac: string | null
  mac_origen: 'puerto' | 'equipo' | null
  mac_puerto: { id: number; nombre: string } | null
  puede_anotar_mac: boolean
  ipv6: EstadoIpv6
  router: ConfiguracionRouter | null
  puede_configurar: boolean
}

export type ModoIpv6 = 'ninguna' | 'auto' | 'manual'

export interface EstadoIpv6 {
  modo: ModoIpv6
  ip: string | null
  prefijo: number | null
  puerta_enlace: string | null
  origen: ModoIpv6 | 'sin_conexion' | 'sin_mac' | 'enlace_local'
  /** Red de la automática: lo único que se sabe si falta la MAC. */
  red: string | null
  /** Router que anuncia la red de la automática. */
  router: string | null
  alertas: string[]
}

export interface DatosIpv6 {
  modo: ModoIpv6
  ip: string | null
  prefijo: number | null
  puerta_enlace: string | null
}

export interface DatosIp {
  modo: 'dhcp' | 'estatica'
  ip: string | null
  prefijo: number | null
  puerta_enlace: string | null
  dns: string | null
  ip_fabrica: string | null
  /** La IP estaba reservada para este equipo: la reserva termina al anotarla. */
  usar_reserva?: boolean
}

export interface DatosRouter {
  interfaz_wan_id?: number | null
  ip_lan: string
  prefijo_lan: number
  dhcp_activo: boolean
  dhcp_inicio: string | null
  dhcp_fin: string | null
  dns: string | null
  salida_internet: boolean
}

/** Un lado de la prueba de conexión; sin id, internet. */
export interface ExtremoPrueba {
  id: number | null
  nombre: string
  icono: string | null
}

export interface PasoPing {
  estado: 'bien' | 'aviso' | 'mal'
  texto: string
  detalle: string | null
}

/** Si dos equipos se comunican, según los cables, las VLAN y las IP registradas. */
export interface ResultadoPing {
  llega: boolean
  resumen: string
  origen: ExtremoPrueba & { ip: string | null }
  destino: ExtremoPrueba & { ip: string | null }
  pasos: PasoPing[]
  solucion: string | null
  /** Equipo donde se arregla. */
  arreglar: { id: number; nombre: string } | null
  /** Equipos por los que pasa, en orden; si no llega, hasta donde se corta. */
  camino: { id: number; nombre: string; icono: string | null; entra: string | null; sale: string | null; piso: { id: number; nombre: string } | null }[]
  /** Equipo donde se detiene y hacia cuál iba, si se corta entre dos. */
  corte: { en: number; hacia: number | null } | null
}

export interface DestinoPing {
  id: number
  nombre: string
  icono: string
  ip: string | null
  lugar: string
}
