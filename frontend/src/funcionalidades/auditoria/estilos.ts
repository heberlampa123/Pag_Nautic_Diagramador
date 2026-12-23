import { Building2, Cable, Download, Library, Network, Router, ShieldCheck, Upload, UsersRound, type LucideIcon } from 'lucide-react'
import type { TonoFicha } from '@/componentes/comunes/Ficha'
import type { TonoPildora } from '@/componentes/comunes/Pildora'
import { tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import type { Modulo, Registro } from './tipos'

const MODULOS: Record<Modulo, { icono: LucideIcon; tono: TonoFicha }> = {
  dispositivos: { icono: Router, tono: tonoDeTipo('router') },
  conexiones: { icono: Cable, tono: tonoDeTipo('switch') },
  red: { icono: Network, tono: tonoDeTipo('access_point') },
  infraestructura: { icono: Building2, tono: tonoDeTipo('servidor') },
  organizacion: { icono: UsersRound, tono: tonoDeTipo('switch') },
  catalogo: { icono: Library, tono: tonoDeTipo('rack') },
  seguridad: { icono: ShieldCheck, tono: tonoDeTipo('firewall') },
}

/** Ícono y color de un registro, según el módulo donde ocurrió. */
export const aspecto = (r: Registro) =>
  r.evento === 'exportacion' || r.evento === 'importacion'
    ? { icono: r.evento === 'exportacion' ? Download : Upload, tono: tonoDeTipo('rack') }
    : MODULOS[r.modulo ?? 'seguridad']

/** Verde lo que agrega, rojo lo que quita o falla, ámbar lo que cambia. */
const TONOS: Record<string, TonoPildora> = {
  creado: 'verde',
  importacion: 'verde',
  actualizado: 'ambar',
  permisos_actualizados: 'ambar',
  eliminado: 'rojo',
  inicio_fallido: 'rojo',
  bloqueo_cuenta: 'rojo',
  exportacion: 'violeta',
}
export const tonoAccion = (evento: string): TonoPildora => TONOS[evento] ?? 'gris'
