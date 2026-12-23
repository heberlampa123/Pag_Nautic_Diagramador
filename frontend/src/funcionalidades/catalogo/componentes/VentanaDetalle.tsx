import type { ComponentType } from 'react'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { useDetalle, type Clase } from '@/hooks/useDetalle'
import { DetallesCable } from './DetallesCable'
import { DetallesCategoria } from './DetallesCategoria'
import { DetallesMarca } from './DetallesMarca'
import { DetallesModelo } from './DetallesModelo'
import { DetallesTipo } from './DetallesTipo'

export interface PropsDetalles {
  id: number
  abierta: boolean
  alCerrar: () => void
}

const DETALLES: Partial<Record<Clase, ComponentType<PropsDetalles>>> = {
  tipo: DetallesTipo,
  modelo: DetallesModelo,
  marca: DetallesMarca,
  categoria: DetallesCategoria,
  cable: DetallesCable,
}

/** Lo que se abrió del catálogo. Con un equipo abierto se oculta, y vuelve al cerrarlo. */
export function VentanaDetalle() {
  const { detalle, cerrar } = useDetalle()
  const { fichaId } = useFicha()
  const Detalles = detalle && DETALLES[detalle.clase]
  return Detalles ? <Detalles key={detalle.id} id={detalle.id} abierta={!fichaId} alCerrar={cerrar} /> : null
}
