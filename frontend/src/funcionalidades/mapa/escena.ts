import type { MapaEdificio, PisoMapa } from './tipos'

/**
 * Geometría del edificio en unidades de mundo, independiente de cómo se dibuje.
 *
 *   x: a lo ancho del edificio (izquierda → derecha)
 *   y: profundidad (frente → fondo; negativo sobresale de la fachada)
 *   z: altura (z = 0 es el nivel del suelo: la planta baja empieza ahí y los sótanos quedan debajo)
 *
 * La fachada es siempre la misma (no representa cuántas aulas hay): solo se ve un edificio.
 * La vista 2D (VistaEdificio2D) dibuja el frente de estas cajas (alzado); una vista 3D
 * futura (por ejemplo, con three.js) puede usarlas como volúmenes sin cambiar nada más.
 */

export interface Punto3 {
  x: number
  y: number
  z: number
}

export interface Caja extends Punto3 {
  ancho: number
  fondo: number
  alto: number
}

/** Ventana de la fachada, dividida en paños por perfiles verticales. */
export interface Ventana extends Caja {
  paneles: number
  /** Tramo del muro de vidrio central: ocupa todo el alto del piso y se une con el de arriba y el de abajo. */
  cortina?: { arriba: boolean; abajo: boolean }
}

export interface PisoEscena {
  id: number
  nombre: string
  nivel: number
  caja: Caja
  ventanas: Ventana[]
  /** Por debajo del nivel del suelo. */
  subterraneo: boolean
  datos: PisoMapa
}

export interface EscenaEdificio {
  caja: Caja
  pisos: PisoEscena[]
  techo: Caja
  puerta: Caja | null
  alero: Caja | null
}

const MEDIDAS = {
  ancho: 360,
  fondo: 120,
  altoPiso: 62,
  techo: 12,
  ventana: { columnas: 6, alto: 26, altoSotano: 10, separacion: 14, borde: 22 },
  puerta: { ancho: 40, alto: 44 },
}

export function construirEscena(mapa: MapaEdificio): EscenaEdificio {
  const m = MEDIDAS
  // La planta baja es el primer piso de nivel 0 o más; los anteriores son sótanos.
  const indiceBaja = mapa.pisos.findIndex((p) => p.nivel >= 0)
  const suelo = indiceBaja === -1 ? mapa.pisos.length : indiceBaja
  const puerta: Caja | null =
    indiceBaja === -1 ? null : { x: (m.ancho - m.puerta.ancho) / 2, y: -1, z: 0, ancho: m.puerta.ancho, fondo: 1, alto: m.puerta.alto }
  const alero: Caja | null = puerta ? { x: puerta.x - 12, y: -16, z: puerta.alto + 2, ancho: puerta.ancho + 24, fondo: 16, alto: 4 } : null
  const anchoVentana = (m.ancho - 2 * m.ventana.borde - (m.ventana.columnas - 1) * m.ventana.separacion) / m.ventana.columnas
  // La fachada en tres bandas: ventanal izquierdo, muro de vidrio central (sobre la entrada) y ventanal derecho;
  // cada banda une dos columnas de ventanas.
  const banda = (j: number) => ({
    x: m.ventana.borde + j * 2 * (anchoVentana + m.ventana.separacion),
    ancho: 2 * anchoVentana + m.ventana.separacion,
  })
  const primeroSobreSuelo = indiceBaja === -1 ? -1 : indiceBaja + 1
  const ultimo = mapa.pisos.length - 1

  const pisos = mapa.pisos.map((p, i): PisoEscena => {
    const z = (i - suelo) * m.altoPiso
    const subterraneo = i < suelo
    const alto = subterraneo ? m.ventana.altoSotano : m.ventana.alto
    // En el sótano, ventanas bajas pegadas al techo del piso.
    const zVentana = subterraneo ? z + m.altoPiso - alto - 8 : z + (m.altoPiso - alto) / 2 + 3
    const ventanas: Ventana[] = []
    for (const j of [0, 1, 2]) {
      const { x, ancho } = banda(j)
      if (j === 1 && i >= primeroSobreSuelo && primeroSobreSuelo !== -1) {
        // Muro de vidrio: de la losa sobre la entrada hasta debajo del techo.
        const desde = i === primeroSobreSuelo ? 8 : 0
        const hasta = i === ultimo ? 8 : 0
        ventanas.push({
          x,
          y: -1,
          z: z + desde,
          ancho,
          fondo: 1,
          alto: m.altoPiso - desde - hasta,
          paneles: 3,
          cortina: { arriba: i < ultimo, abajo: i > primeroSobreSuelo },
        })
        continue
      }
      // En la planta baja, el centro es la entrada.
      if (j === 1 && i === indiceBaja && puerta) continue
      ventanas.push({ x, y: -1, z: zVentana, ancho, fondo: 1, alto, paneles: subterraneo ? 2 : 3 })
    }
    return {
      id: p.id,
      nombre: p.nombre,
      nivel: p.nivel,
      caja: { x: 0, y: 0, z, ancho: m.ancho, fondo: m.fondo, alto: m.altoPiso },
      ventanas,
      subterraneo,
      datos: p,
    }
  })

  const arriba = (mapa.pisos.length - suelo) * m.altoPiso
  const abajo = -suelo * m.altoPiso
  return {
    caja: { x: 0, y: 0, z: abajo, ancho: m.ancho, fondo: m.fondo, alto: arriba - abajo + m.techo },
    pisos,
    techo: { x: -4, y: -4, z: arriba, ancho: m.ancho + 8, fondo: m.fondo + 8, alto: m.techo },
    puerta,
    alero,
  }
}
