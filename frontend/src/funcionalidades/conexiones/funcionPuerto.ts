/** Función de un puerto: en un router, WAN (internet u otro router) o LAN (sus equipos). */
export type FuncionPuerto = 'wan' | 'lan' | null

/** Colores como en los routers reales: el WAN azul y los LAN amarillos. */
export const ESTILO_FUNCION = {
  wan: { borde: 'stroke-blue-600', bordeCss: 'border-blue-600', insignia: 'bg-blue-600 text-white', texto: 'fill-blue-700 dark:fill-blue-300' },
  lan: { borde: 'stroke-amber-500', bordeCss: 'border-amber-400', insignia: 'bg-amber-400 text-amber-950', texto: 'fill-amber-700 dark:fill-amber-300' },
} as const

export const AYUDA_FUNCION = {
  wan: 'Hacia internet u otro router',
  lan: 'Para PC, switch o access point',
} as const

/** Rótulo de cada puerto: «WAN» y los LAN numerados desde 1, como en el frente del router. */
export function rotulosFuncion(puertos: { id: number; funcion?: FuncionPuerto }[]): Map<number, string> {
  const rotulos = new Map<number, string>()
  let lan = 0
  for (const p of puertos) {
    if (p.funcion === 'wan') rotulos.set(p.id, 'WAN')
    else if (p.funcion === 'lan') rotulos.set(p.id, `LAN${++lan}`)
  }
  return rotulos
}
