import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { usePlanRedes } from '../hooks'
import type { PropuestaRed } from '../tipos'

/** Red del plan para un router: llena sus datos en lugar de escribirlos. Las de una VLAN se proponen al agregar esa VLAN. */
export function ElegirRed({ id, ipLan, alElegir }: { id: string; ipLan: string; alElegir: (p: PropuestaRed) => void }) {
  const { data } = usePlanRedes()
  const redes = data?.redes.filter((r) => r.propuesta && (!r.vlan || r.vlan.numero === 1)) ?? []
  if (redes.length === 0) return null
  return (
    <CampoSeleccion
      id={id}
      etiqueta="Red del plan"
      marcador="Elija para llenar los datos…"
      items={redes.map((r) => ({ value: String(r.id), label: [r.red, r.descripcion].filter(Boolean).join(' · ') }))}
      valor={String(redes.find((r) => r.propuesta?.ip_lan === ipLan.trim())?.id ?? '') || null}
      alCambiar={(v) => {
        const p = redes.find((r) => r.id === Number(v))?.propuesta
        if (p) alElegir(p)
      }}
    />
  )
}
