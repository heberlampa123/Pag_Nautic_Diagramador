import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { useDetalle } from '@/hooks/useDetalle'
import { DetallesCustodio } from './DetallesCustodio'
import { DetallesUnidad } from './DetallesUnidad'

/** La unidad o el custodio de la dirección. Con un equipo abierto se oculta, y vuelve al cerrarlo. */
export function VentanaDetalle() {
  const { detalle, cerrar } = useDetalle()
  const { fichaId } = useFicha()
  const Detalles = detalle?.clase === 'unidad' ? DetallesUnidad : detalle?.clase === 'custodio' ? DetallesCustodio : null
  if (!detalle || !Detalles) return null
  return <Detalles key={detalle.id} id={detalle.id} abierta={!fichaId} alCerrar={cerrar} />
}
