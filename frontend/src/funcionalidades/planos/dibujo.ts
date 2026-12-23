/**
 * Plano dibujado en el sistema: muros, puertas, ventanas y escaleras en las mismas unidades del plano.
 * Aquí solo hay datos y geometría; el SVG está en `componentes/DibujoPlano.tsx`.
 */
export interface Punto {
  x: number
  y: number
}

export interface Muro {
  id: number
  x1: number
  y1: number
  x2: number
  y2: number
  exterior: boolean
}

/** Puerta o ventana sobre un muro. */
export interface Abertura {
  id: number
  muro: number
  tipo: 'puerta' | 'ventana'
  /** Distancia desde el primer extremo del muro. */
  centro: number
  ancho: number
  /** Solo puertas: +1 pone la bisagra al otro lado; +2 abre hacia el otro lado del muro. */
  giro: number
}

export interface Escalera {
  id: number
  x: number
  y: number
  ancho: number
  alto: number
  /** Hacia dónde sube: 0 arriba, 1 derecha, 2 abajo, 3 izquierda. */
  giro: number
}

export interface Lugar extends Punto {
  id: number
}

export interface Dibujo {
  mostrar_fondo: boolean
  muros: Muro[]
  aberturas: Abertura[]
  escaleras: Escalera[]
  /** Solo en el borrador de un plano generado: dónde quedan los ambientes y los equipos de áreas comunes al guardarlo. */
  posiciones?: { ambientes: (Lugar & { ancho: number; alto: number })[]; dispositivos: Lugar[] }
}

export const DIBUJO_VACIO: Dibujo = { mostrar_fondo: false, muros: [], aberturas: [], escaleras: [] }

/** Medidas iniciales: un ambiente nuevo mide 260 × 180. */
export const ANCHO_INICIAL = { puerta: 40, ventana: 60 } as const
export const ESCALERA_INICIAL = { ancho: 80, alto: 140 }
export const ANCHO_MINIMO = 10
const LARGO_MINIMO = 4

export const grosor = (m: Muro) => (m.exterior ? 10 : 6)
export const largo = (m: Muro) => Math.hypot(m.x2 - m.x1, m.y2 - m.y1)
export const extremos = (m: Muro): [Punto, Punto] => [
  { x: m.x1, y: m.y1 },
  { x: m.x2, y: m.y2 },
]
const distancia = (a: Punto, b: Punto) => Math.hypot(a.x - b.x, a.y - b.y)
const limitar = (v: number, min: number, max: number) => Math.min(Math.max(v, min), Math.max(min, max))

export const siguienteId = (d: Dibujo) => Math.max(0, ...[...d.muros, ...d.aberturas, ...d.escaleras].map((e) => e.id)) + 1

/** Punto del muro a esa distancia de su primer extremo. */
export function puntoEn(m: Muro, d: number): Punto {
  const l = largo(m) || 1
  return { x: m.x1 + ((m.x2 - m.x1) * d) / l, y: m.y1 + ((m.y2 - m.y1) * d) / l }
}

/** Lugar del muro más cercano a un punto. */
export function proyectar(m: Muro, p: Punto): { centro: number; distancia: number } {
  const l = largo(m) || 1
  const centro = limitar(((p.x - m.x1) * (m.x2 - m.x1) + (p.y - m.y1) * (m.y2 - m.y1)) / l, 0, l)
  return { centro, distancia: distancia(p, puntoEn(m, centro)) }
}

export function muroCercano(muros: Muro[], p: Punto, tolerancia: number): { muro: Muro; centro: number } | null {
  let mejor: { muro: Muro; centro: number; distancia: number } | null = null
  for (const muro of muros) {
    const r = proyectar(muro, p)
    if (r.distancia <= tolerancia && (!mejor || r.distancia < mejor.distancia)) mejor = { muro, ...r }
  }
  return mejor
}

/** Tramos macizos del muro: lo que queda entre sus puertas y ventanas. */
function tramos(m: Muro, aberturas: Abertura[]): [number, number][] {
  const l = largo(m)
  const huecos = aberturas
    .filter((a) => a.muro === m.id)
    .map((a) => [a.centro - a.ancho / 2, a.centro + a.ancho / 2] as const)
    .sort((a, b) => a[0] - b[0])
  const r: [number, number][] = []
  let desde = 0
  for (const [a, b] of huecos) {
    if (a > desde) r.push([desde, a])
    desde = Math.max(desde, b)
  }
  if (desde < l) r.push([desde, l])
  return r
}

/** Todos los muros en un solo trazo relleno: en las esquinas no se nota la unión. */
export function trazoMuros(d: Dibujo): string {
  return d.muros
    .flatMap((m) => {
      const l = largo(m) || 1
      const g = grosor(m) / 2
      const u = { x: (m.x2 - m.x1) / l, y: (m.y2 - m.y1) / l }
      return tramos(m, d.aberturas).map(([a, b]) => {
        // En los extremos del muro se alarga medio grosor para cerrar la esquina.
        const p = puntoEn(m, a === 0 ? -g : a)
        const q = puntoEn(m, b === l ? l + g : b)
        const n = { x: -u.y * g, y: u.x * g }
        const e = (v: number) => v.toFixed(1)
        return `M${e(p.x + n.x)} ${e(p.y + n.y)}L${e(q.x + n.x)} ${e(q.y + n.y)}L${e(q.x - n.x)} ${e(q.y - n.y)}L${e(p.x - n.x)} ${e(p.y - n.y)}Z`
      })
    })
    .join('')
}

/** Rectángulo que ocupa el dibujo, con el arco de las puertas. */
export function limites(d: Dibujo) {
  const puntos = [
    ...d.muros.flatMap(extremos),
    ...d.escaleras.flatMap((e) => [
      { x: e.x, y: e.y },
      { x: e.x + e.ancho, y: e.y + e.alto },
    ]),
  ]
  const margen = 8 + Math.max(0, ...d.aberturas.filter((a) => a.tipo === 'puerta').map((a) => a.ancho))
  const xs = puntos.map((p) => p.x)
  const ys = puntos.map((p) => p.y)
  const x = Math.min(...xs) - margen
  const y = Math.min(...ys) - margen
  return { x, y, ancho: Math.max(...xs) + margen - x, alto: Math.max(...ys) + margen - y }
}

interface Ayudas {
  muros: Muro[]
  /** Esquinas de los ambientes: también alinean. */
  guias: Punto[]
  /** Distancia a la que atrae un punto, en unidades del plano. */
  tolerancia: number
}

/** Coordenada alineada con la de otro punto o, si no hay una cerca, en múltiplos de 5. */
function alinear(v: number, otras: number[], tolerancia: number): number {
  let mejor = Math.round(v / 5) * 5
  let cerca = tolerancia
  for (const o of otras) {
    if (Math.abs(o - v) < cerca) {
      cerca = Math.abs(o - v)
      mejor = o
    }
  }
  return mejor
}

/**
 * Dónde cae el puntero al dibujar: primero la punta de otro muro, luego sobre un muro y, si no, alineado.
 * Con `desde`, el muro sale recto (horizontal o vertical) salvo que se pida `libre`.
 */
export function ajustar(p: Punto, { muros, guias, tolerancia }: Ayudas, desde?: Punto | null, libre = false): Punto {
  const puntas = muros.flatMap(extremos)
  const recto = !!desde && !libre
  const enEje = (q: Punto) => !recto || q.x === desde.x || q.y === desde.y
  const punta = puntas
    .filter((q) => enEje(q) && distancia(p, q) <= tolerancia)
    .sort((a, b) => distancia(p, a) - distancia(p, b))[0]
  if (punta) return punta

  const todas = [...puntas, ...guias]
  const xs = todas.map((q) => q.x)
  const ys = todas.map((q) => q.y)
  if (recto) {
    return Math.abs(p.x - desde.x) >= Math.abs(p.y - desde.y)
      ? { x: alinear(p.x, xs, tolerancia), y: desde.y }
      : { x: desde.x, y: alinear(p.y, ys, tolerancia) }
  }
  const sobre = muroCercano(muros, p, tolerancia)
  if (sobre) {
    const q = puntoEn(sobre.muro, sobre.centro)
    // Sobre un muro recto se conserva su línea y se alinea la otra coordenada.
    if (sobre.muro.y1 === sobre.muro.y2) return { x: alinear(q.x, xs, tolerancia), y: sobre.muro.y1 }
    if (sobre.muro.x1 === sobre.muro.x2) return { x: sobre.muro.x1, y: alinear(q.y, ys, tolerancia) }
    return { x: Math.round(q.x), y: Math.round(q.y) }
  }
  return { x: alinear(p.x, xs, tolerancia), y: alinear(p.y, ys, tolerancia) }
}

/** La abertura entra en el muro sin pisar otra; `null` si no hay lugar. */
export function encajar(d: Dibujo, m: Muro, a: Omit<Abertura, 'muro'>): Abertura | null {
  const l = largo(m)
  const ancho = Math.floor(Math.min(a.ancho, l))
  if (ancho < ANCHO_MINIMO) return null
  const centro = limitar(Math.round(a.centro), Math.ceil(ancho / 2), Math.floor(l - ancho / 2))
  const choca = d.aberturas.some((o) => o.id !== a.id && o.muro === m.id && Math.abs(o.centro - centro) < (o.ancho + ancho) / 2)
  return choca ? null : { ...a, muro: m.id, ancho, centro }
}

/** Mueve puntas de muros; las puertas y ventanas se quedan en su lugar y se descarta lo que ya no cabe. */
function conPuntas(d: Dibujo, mover: (p: Punto, m: Muro) => Punto): Dibujo {
  const antes = new Map(d.muros.map((m) => [m.id, m]))
  const muros = d.muros
    .map((m) => {
      const [a, b] = extremos(m).map((p) => mover(p, m))
      return a.x === m.x1 && a.y === m.y1 && b.x === m.x2 && b.y === m.y2 ? m : { ...m, x1: a.x, y1: a.y, x2: b.x, y2: b.y }
    })
    .filter((m) => largo(m) >= LARGO_MINIMO)
  let r: Dibujo = { ...d, muros, aberturas: [] }
  const ahora = new Map(muros.map((m) => [m.id, m]))
  for (const a of d.aberturas) {
    const m = ahora.get(a.muro)
    if (!m) continue
    const previo = antes.get(a.muro)!
    const nueva = m === previo ? a : encajar(r, m, { ...a, centro: proyectar(m, puntoEn(previo, a.centro)).centro })
    if (nueva) r = { ...r, aberturas: [...r.aberturas, nueva] }
  }
  return r
}

const mismo = (a: Punto, b: Punto) => a.x === b.x && a.y === b.y

/** Arrastrar una esquina: van con ella todos los muros que llegan ahí. */
export function moverPunta(d: Dibujo, punta: Punto, p: Punto, ayudas: Omit<Ayudas, 'muros'>): Dibujo {
  const quietos = d.muros.filter((m) => !extremos(m).some((e) => mismo(e, punta)))
  const fijas = d.muros.filter((m) => !quietos.includes(m)).flatMap((m) => extremos(m).filter((e) => !mismo(e, punta)))
  const destino = ajustar(p, { ...ayudas, muros: quietos, guias: [...ayudas.guias, ...fijas] })
  return conPuntas(d, (e) => (mismo(e, punta) ? destino : e))
}

/** Arrastrar un muro: se mueve de costado y estira los que terminan en él. */
export function moverMuro(d: Dibujo, id: number, delta: Punto, ayudas: Omit<Ayudas, 'muros'>): Dibujo {
  const m = d.muros.find((x) => x.id === id)
  if (!m) return d
  const l = largo(m) || 1
  const normal = { x: -(m.y2 - m.y1) / l, y: (m.x2 - m.x1) / l }
  const otras = [...d.muros.filter((x) => x.id !== id).flatMap(extremos), ...ayudas.guias]
  let paso: Punto
  if (m.y1 === m.y2) paso = { x: 0, y: alinear(m.y1 + delta.y, otras.map((q) => q.y), ayudas.tolerancia) - m.y1 }
  else if (m.x1 === m.x2) paso = { x: alinear(m.x1 + delta.x, otras.map((q) => q.x), ayudas.tolerancia) - m.x1, y: 0 }
  else {
    const k = delta.x * normal.x + delta.y * normal.y
    paso = { x: Math.round(normal.x * k), y: Math.round(normal.y * k) }
  }
  // Un muro en la misma dirección no se estira: quedaría torcido.
  const paralelo = (o: Muro) => Math.abs((o.x2 - o.x1) * normal.x + (o.y2 - o.y1) * normal.y) / (largo(o) || 1) < 0.02
  return conPuntas(d, (p, o) =>
    o.id === id || (!paralelo(o) && proyectar(m, p).distancia < 1.5) ? { x: p.x + paso.x, y: p.y + paso.y } : p,
  )
}

/** Quita un elemento; con el muro se van sus puertas y ventanas. */
export const quitar = (d: Dibujo, id: number): Dibujo => ({
  ...d,
  muros: d.muros.filter((m) => m.id !== id),
  aberturas: d.aberturas.filter((a) => a.id !== id && a.muro !== id),
  escaleras: d.escaleras.filter((e) => e.id !== id),
})

/** Rectángulo entre dos esquinas, con un mínimo de 20 y en múltiplos de 5. */
export function rectangulo(a: Punto, b: Punto) {
  const cinco = (v: number) => Math.round(v / 5) * 5
  const x = cinco(Math.min(a.x, b.x))
  const y = cinco(Math.min(a.y, b.y))
  return { x, y, ancho: Math.max(20, cinco(Math.max(a.x, b.x)) - x), alto: Math.max(20, cinco(Math.max(a.y, b.y)) - y) }
}

/** «Muro», «Puerta», «Ventana» o «Escalera»; `null` si la pieza ya no está. */
export function nombrePieza(d: Dibujo, id: number | null): string | null {
  if (d.muros.some((m) => m.id === id)) return 'Muro'
  if (d.escaleras.some((e) => e.id === id)) return 'Escalera'
  const abertura = d.aberturas.find((a) => a.id === id)
  return abertura ? (abertura.tipo === 'puerta' ? 'Puerta' : 'Ventana') : null
}
