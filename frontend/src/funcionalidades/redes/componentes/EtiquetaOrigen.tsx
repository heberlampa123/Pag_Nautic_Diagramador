import { ORIGENES_IP } from '../origenes'
import type { OrigenDireccion } from '../tipos'

export function EtiquetaOrigen({ origen }: { origen: OrigenDireccion }) {
  const { texto, ayuda, color } = ORIGENES_IP[origen]
  return (
    <span title={ayuda} className={`shrink-0 rounded-full px-2 py-0.5 text-xs ${color}`}>
      {texto}
    </span>
  )
}
