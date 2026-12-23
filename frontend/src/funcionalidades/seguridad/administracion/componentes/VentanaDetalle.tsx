import type { ComponentType } from 'react'
import { useDetalle, type Clase } from '@/hooks/useDetalle'
import { DetallesPermiso } from './DetallesPermiso'
import { DetallesRol } from './DetallesRol'
import { DetallesUsuario } from './DetallesUsuario'

const DETALLES: Partial<Record<Clase, ComponentType<{ id: number; alCerrar: () => void }>>> = {
  usuario: DetallesUsuario,
  rol: DetallesRol,
  permiso: DetallesPermiso,
}

/** El usuario, rol o permiso de la dirección: se pasa de uno a otro sin cambiar de pantalla. */
export function VentanaDetalle() {
  const { detalle, cerrar } = useDetalle()
  const Detalles = detalle && DETALLES[detalle.clase]
  return Detalles ? <Detalles key={detalle.id} id={detalle.id} alCerrar={cerrar} /> : null
}
