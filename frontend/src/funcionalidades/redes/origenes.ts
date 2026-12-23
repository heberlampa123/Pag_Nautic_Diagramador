import type { OrigenDireccion } from './tipos'

const GRIS = 'bg-muted text-muted-foreground'

/**
 * Cómo se nombra una IP en todo el sistema: «anotada» es la que alguien escribió porque es la real del equipo;
 * «simulada», la que el sistema calcula con el DHCP del diagrama y puede no ser la real.
 */
export const ORIGENES_IP: Record<OrigenDireccion, { texto: string; ayuda: string; color: string }> = {
  estatica: { texto: 'Anotada', ayuda: 'IP real, escrita a mano', color: 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300' },
  dhcp: { texto: 'Simulada', ayuda: 'La calcula el sistema con el DHCP del diagrama: puede no ser la real', color: GRIS },
  router: { texto: 'Puerta de enlace', ayuda: 'IP del router en esta red', color: 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300' },
  fabrica: { texto: 'De fábrica', ayuda: 'IP de la etiqueta del equipo', color: GRIS },
  reservada: { texto: 'Reservada', ayuda: 'Apartada para un equipo que todavía no está', color: 'bg-violet-100 text-violet-800 dark:bg-violet-500/15 dark:text-violet-300' },
}
