import { COLOR_TRONCAL } from '../colores'
import { textoVlanPuerto, type VlanPuerto } from '../tipos'

/** VLAN de un puerto con su color; corta, para una fila: «30» o «Troncal». */
export function EtiquetaVlan({ vlan, corta = false }: { vlan: VlanPuerto | null; corta?: boolean }) {
  if (!vlan) return <span className="text-muted-foreground">Sin VLAN</span>
  return (
    <span className="flex min-w-0 shrink-0 items-center gap-1.5 text-xs" title={textoVlanPuerto(vlan)}>
      <span className="size-2.5 shrink-0 rounded-sm" style={{ background: vlan.acceso?.color ?? COLOR_TRONCAL }} aria-hidden />
      <span className="truncate">{corta ? (vlan.modo === 'acceso' ? `VLAN ${vlan.acceso?.numero}` : 'Troncal') : textoVlanPuerto(vlan)}</span>
    </span>
  )
}
