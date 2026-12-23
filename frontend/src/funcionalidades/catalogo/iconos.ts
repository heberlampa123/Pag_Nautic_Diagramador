import type { LucideIcon } from 'lucide-react'
import {
  BatteryCharging,
  Box,
  BrickWallFire,
  Cable,
  Cctv,
  Container,
  Cpu,
  Database,
  EthernetPort,
  HardDrive,
  Laptop,
  Network,
  PcCase,
  Phone,
  Plug,
  Printer,
  Projector,
  RadioTower,
  RectangleEllipsis,
  Router,
  Rows4,
  Server,
  Tv,
  Wifi,
} from 'lucide-react'

/** Biblioteca de íconos de tipos (los mismos códigos que TipoDispositivo::ICONOS en el backend). */
export const ICONOS: Record<string, { nombre: string; icono: LucideIcon }> = {
  pc: { nombre: 'PC', icono: PcCase },
  laptop: { nombre: 'Laptop', icono: Laptop },
  estacion_trabajo: { nombre: 'Estación de trabajo', icono: Cpu },
  router: { nombre: 'Router', icono: Router },
  switch: { nombre: 'Switch', icono: Network },
  access_point: { nombre: 'Access point', icono: Wifi },
  firewall: { nombre: 'Firewall', icono: BrickWallFire },
  servidor: { nombre: 'Servidor', icono: Server },
  nas: { nombre: 'NAS', icono: HardDrive },
  almacenamiento: { nombre: 'Almacenamiento', icono: Database },
  rack: { nombre: 'Rack', icono: Rows4 },
  gabinete: { nombre: 'Gabinete', icono: Container },
  patch_panel: { nombre: 'Patch panel', icono: RectangleEllipsis },
  odf: { nombre: 'Distribuidor de fibra', icono: Cable },
  punto_red: { nombre: 'Punto de red', icono: EthernetPort },
  impresora: { nombre: 'Impresora', icono: Printer },
  telefono: { nombre: 'Teléfono', icono: Phone },
  camara: { nombre: 'Cámara', icono: Cctv },
  ups: { nombre: 'UPS', icono: BatteryCharging },
  pdu: { nombre: 'PDU', icono: Plug },
  proyector: { nombre: 'Proyector', icono: Projector },
  pantalla: { nombre: 'Pantalla', icono: Tv },
  antena: { nombre: 'Antena', icono: RadioTower },
  generico: { nombre: 'Genérico', icono: Box },
}

export const iconoDeTipo = (codigo: string): LucideIcon => ICONOS[codigo]?.icono ?? Box

/**
 * Color de cada familia de equipos, para reconocerlos de un vistazo en los diagramas: núcleo azul, switches
 * verde azulado, inalámbricos violeta, servidores índigo, energía ámbar, pasivos y racks gris; los finales neutros.
 * Fondos opacos: los cables pasan por debajo del ícono sin verse a través.
 */
const TONOS = {
  nucleo: { icono: 'text-blue-600 dark:text-blue-300', fondo: 'bg-blue-50 dark:bg-blue-950' },
  seguridad: { icono: 'text-rose-600 dark:text-rose-300', fondo: 'bg-rose-50 dark:bg-rose-950' },
  distribucion: { icono: 'text-teal-600 dark:text-teal-300', fondo: 'bg-teal-50 dark:bg-teal-950' },
  inalambrico: { icono: 'text-violet-600 dark:text-violet-300', fondo: 'bg-violet-50 dark:bg-violet-950' },
  servidor: { icono: 'text-indigo-600 dark:text-indigo-300', fondo: 'bg-indigo-50 dark:bg-indigo-950' },
  energia: { icono: 'text-amber-600 dark:text-amber-300', fondo: 'bg-amber-50 dark:bg-amber-950' },
  pasivo: { icono: 'text-zinc-600 dark:text-zinc-300', fondo: 'bg-zinc-100 dark:bg-zinc-800' },
  final: { icono: 'text-slate-700 dark:text-slate-200', fondo: 'bg-card' },
} as const

const FAMILIA: Record<string, keyof typeof TONOS> = {
  router: 'nucleo',
  firewall: 'seguridad',
  switch: 'distribucion',
  access_point: 'inalambrico',
  antena: 'inalambrico',
  servidor: 'servidor',
  nas: 'servidor',
  almacenamiento: 'servidor',
  ups: 'energia',
  pdu: 'energia',
  rack: 'pasivo',
  gabinete: 'pasivo',
  patch_panel: 'pasivo',
  odf: 'pasivo',
  punto_red: 'pasivo',
}

export const tonoDeTipo = (codigo: string) => TONOS[FAMILIA[codigo] ?? 'final']
