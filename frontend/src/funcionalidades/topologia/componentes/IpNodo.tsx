import { ORIGENES_IP } from '@/funcionalidades/redes/origenes'
import type { OrigenIp } from '../tipos'

/** IP bajo un equipo del diagrama: azul la anotada (real), gris cursiva la simulada. */
export function IpNodo({ ip, origen, className }: { ip: string | null | undefined; origen: OrigenIp | null | undefined; className: string }) {
  if (!ip) return null
  const anotada = origen === 'estatica'
  return (
    <span
      title={anotada ? `Anotada: ${ORIGENES_IP.estatica.ayuda}` : `Simulada: ${ORIGENES_IP.dhcp.ayuda}`}
      className={`rounded bg-canvas/80 px-0.5 font-mono leading-none ${anotada ? 'font-semibold text-blue-700 dark:text-blue-300' : 'text-muted-foreground italic'} ${className}`}
    >
      {ip}
    </span>
  )
}
