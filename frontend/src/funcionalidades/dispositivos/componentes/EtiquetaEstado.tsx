import { Pildora, type TonoPildora } from '@/componentes/comunes/Pildora'
import { ESTADOS, type EstadoDispositivo } from '../tipos'

/** Color de cada estado: verde en uso, ámbar en mantenimiento, rojo averiado. */
const TONO: Record<EstadoDispositivo, TonoPildora> = {
  en_uso: 'verde',
  en_almacen: 'violeta',
  en_mantenimiento: 'ambar',
  averiado: 'rojo',
  dado_de_baja: 'gris',
}

export const EtiquetaEstado = ({ estado }: { estado: EstadoDispositivo }) => <Pildora tono={TONO[estado]}>{ESTADOS[estado]}</Pildora>

/** Días antes del vencimiento en que la garantía pasa a «Por vencer». */
const AVISO_GARANTIA = 60

/** Garantía vigente (verde), por vencer (ámbar) o vencida (rojo). `hasta`: "2028-01-10", ese día incluido. */
export function EtiquetaGarantia({ hasta }: { hasta: string }) {
  const [a, m, d] = hasta.split('-').map(Number)
  const hoy = new Date()
  const dias = Math.round((Date.UTC(a!, m! - 1, d) - Date.UTC(hoy.getFullYear(), hoy.getMonth(), hoy.getDate())) / 86_400_000)
  if (dias < 0) return <Pildora tono="rojo">Vencida</Pildora>
  if (dias <= AVISO_GARANTIA) return <Pildora tono="ambar">Por vencer</Pildora>
  return <Pildora tono="verde">Vigente</Pildora>
}
