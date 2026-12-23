import type { CableTopologia, NodoTopologia } from './tipos'

export interface Enlace {
  id: string
  origen: number
  destino: number
  /** Cables reales (uno, o la cadena a través de pasivos ocultos). */
  cables: CableTopologia[]
  medio: string
  /** Nombres de los pasivos ocultos por los que pasa. */
  via: string[]
}

/** PC–roseta–patch panel–switch se dibuja como una línea directa PC–switch. */
function enlaces(nodos: NodoTopologia[], cables: CableTopologia[]): Enlace[] {
  const porId = new Map(nodos.map((n) => [n.id, n]))
  const pasivo = (id: number) => porId.get(id)?.tipo.es_pasivo ?? false
  const vecinos = new Map<number, CableTopologia[]>()
  for (const c of cables) {
    for (const id of [c.a.dispositivo_id, c.b.dispositivo_id]) vecinos.set(id, [...(vecinos.get(id) ?? []), c])
  }
  const resultado: Enlace[] = cables
    .filter((c) => !pasivo(c.a.dispositivo_id) && !pasivo(c.b.dispositivo_id))
    .map((c) => ({ id: `c${c.id}`, origen: c.a.dispositivo_id, destino: c.b.dispositivo_id, cables: [c], medio: c.medio, via: [] }))
  const vistos = new Set<string>()
  // Desde cada equipo activo, se recorre por pasivos hasta llegar a otro activo. Siempre empieza el de menor id:
  // los dobleces del cable se guardan en ese sentido y al revés se dibujarían cruzados.
  for (const inicio of nodos.filter((n) => !n.tipo.es_pasivo).sort((a, b) => a.id - b.id)) {
    for (const primero of vecinos.get(inicio.id) ?? []) {
      // Extremo al que llega el cable: equipo y puerto.
      let llegada = primero.a.dispositivo_id === inicio.id ? primero.b : primero.a
      let actual = llegada.dispositivo_id
      if (!pasivo(actual)) continue
      const camino = [primero]
      const via: string[] = []
      const visitados = new Set([inicio.id])
      while (pasivo(actual) && !visitados.has(actual)) {
        visitados.add(actual)
        via.push(porId.get(actual)!.nombre)
        // La señal sigue por el mismo puerto (P2 delante → P2 detrás), no por otro puerto del pasivo.
        const puerto = llegada.interfaz_id
        const siguiente = (vecinos.get(actual) ?? []).find(
          (c) => !camino.includes(c) && ((c.a.dispositivo_id === actual && c.a.interfaz_id === puerto) || (c.b.dispositivo_id === actual && c.b.interfaz_id === puerto)),
        )
        if (!siguiente) break
        camino.push(siguiente)
        llegada = siguiente.a.dispositivo_id === actual && siguiente.a.interfaz_id === puerto ? siguiente.b : siguiente.a
        actual = llegada.dispositivo_id
      }
      if (pasivo(actual) || actual === inicio.id) continue
      const clave = camino
        .map((c) => c.id)
        .sort((a, b) => a - b)
        .join('-')
      if (vistos.has(clave)) continue
      vistos.add(clave)
      resultado.push({ id: `v${clave}`, origen: inicio.id, destino: actual, cables: camino, medio: primero.medio, via })
    }
  }
  return resultado
}

/**
 * Solo conexiones directas entre equipos. PC → roseta → patch panel → switch
 * es una línea PC → switch, y una cadena que termina en un pasivo (roseta sin equipo) no se dibuja.
 */
export function enlacesDirectos(nodos: NodoTopologia[], cables: CableTopologia[]): Enlace[] {
  const pasivos = new Set(nodos.filter((n) => n.tipo.es_pasivo).map((n) => n.id))
  return enlaces(nodos, cables).filter((e) => !pasivos.has(e.origen) && !pasivos.has(e.destino))
}
