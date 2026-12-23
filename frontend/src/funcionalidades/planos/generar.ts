import { ANCHO_INICIAL, encajar, muroCercano, puntoEn, siguienteId, type Dibujo, type Escalera, type Lugar, type Muro, type Punto } from './dibujo'

/** Un ambiente en el plano: su esquina y su tamaño. */
interface Rectangulo extends Punto {
  id: number
  ancho: number
  alto: number
}

interface Contorno {
  x1: number
  y1: number
  x2: number
  y2: number
}

/** Un piso del edificio. Los que no se generan también cuentan: dan el tamaño del edificio y el lugar de la escalera. */
export interface PisoPorGenerar {
  id: number
  generar: boolean
  ambientes: Rectangulo[]
  /** Equipos de las áreas comunes. */
  comunes: Lugar[]
  dibujo: Dibujo | null
  /** Pone los ambientes a los lados de un pasillo; si no, los muros siguen el lugar que ya tienen. */
  acomodar: boolean
  /** La planta baja lleva la puerta de entrada al edificio. */
  entrada: boolean
}

const PASILLO = 100
const CAJA_ESCALERA = 100
/** Bordes a menos de esta distancia son el mismo muro. */
const UNION = 25
const ANCHO_ENTRADA = 50
/** Los ambientes crecen hasta este ancho promedio para llenar su fila; lo demás queda libre. Fijo, para que repetir dé el mismo plano. */
const ANCHO_ESTIRADO = 400

const cinco = (v: number) => Math.round(v / 5) * 5
const suma = (rs: Rectangulo[]) => rs.reduce((t, r) => t + r.ancho, 0)

/** En orden de lectura: por filas y, dentro de cada una, de izquierda a derecha. */
function porFilas(rs: Rectangulo[]): Rectangulo[] {
  const filas: Rectangulo[][] = []
  for (const r of [...rs].sort((a, b) => a.y - b.y || a.x - b.x || a.id - b.id)) {
    const fila = filas.find(([f]) => r.y < f.y + f.alto / 2)
    if (fila) fila.push(r)
    else filas.push([r])
  }
  return filas.flatMap((f) => f.sort((a, b) => a.x - b.x))
}

/** Estira los ambientes de un lado para que lo llenen, sin exagerar; ninguno se achica: sus equipos siguen dentro. */
function enFila(rs: Rectangulo[], x: number, y: number, disponible: number, alto: number): Rectangulo[] {
  const tope = Math.max(suma(rs), rs.length * ANCHO_ESTIRADO)
  const ancho = disponible - tope < 100 ? disponible : tope
  const sobra = ancho - suma(rs)
  let desde = x
  let acumulado = 0
  return rs.map((r, i) => {
    acumulado += r.ancho
    const hasta = i === rs.length - 1 ? x + ancho : x + cinco(acumulado + (sobra * acumulado) / suma(rs))
    const nuevo = { id: r.id, x: desde, y, ancho: hasta - desde, alto }
    desde = hasta
    return nuevo
  })
}

/** Los ambientes repartidos en dos filas, lo más parejas posible (la de abajo comparte con la escalera). */
function dosFilas(rs: Rectangulo[], caja: number): [Rectangulo[], Rectangulo[]] {
  const orden = porFilas(rs).map((r) => ({ ...r, ancho: Math.ceil(r.ancho / 5) * 5, alto: Math.ceil(r.alto / 5) * 5 }))
  let corte = orden.length
  let diferencia = Infinity
  for (let i = 1; i < orden.length; i++) {
    const d = Math.abs(suma(orden.slice(0, i)) - suma(orden.slice(i)) - caja)
    if (d < diferencia) {
      diferencia = d
      corte = i
    }
  }
  return [orden.slice(0, corte), orden.slice(corte)]
}

/** Forma común de los pisos que se acomodan: mismo contorno, mismo pasillo y la escalera en el mismo lugar. */
interface Casco {
  contorno: Contorno
  altoArriba: number
  altoAbajo: number
  /** Ancho para los ambientes de cada fila, sin la escalera. */
  anchoArriba: number
  anchoAbajo: number
  escalera: Omit<Escalera, 'id'> | null
}

function cascoDe(pisos: PisoPorGenerar[], conEscalera: boolean): Casco | null {
  const usados = pisos.filter((p) => p.acomodar && p.ambientes.length)
  if (!usados.length) return null
  const caja = conEscalera ? CAJA_ESCALERA : 0
  const filas = usados.map((p) => dosFilas(p.ambientes, caja))
  const mayor = (rs: Rectangulo[][], de: (r: Rectangulo[]) => number) => Math.max(0, ...rs.map(de))
  const alto = (rs: Rectangulo[]) => Math.max(0, ...rs.map((r) => r.alto))
  const arriba = filas.map((f) => f[0])
  const abajo = filas.map((f) => f[1])
  const altoArriba = mayor(arriba, alto)
  const altoAbajo = mayor(abajo, alto)
  const escaleraAbajo = altoAbajo > 0
  const total = Math.max(mayor(arriba, suma) + (escaleraAbajo ? 0 : caja), mayor(abajo, suma) + (escaleraAbajo ? caja : 0))
  const x = cinco(Math.min(...usados.flatMap((p) => p.ambientes.map((r) => r.x))))
  const y = cinco(Math.min(...usados.flatMap((p) => p.ambientes.map((r) => r.y))))
  const fondo = escaleraAbajo ? altoAbajo : altoArriba
  const largo = Math.min(fondo - 15, 160)
  return {
    contorno: { x1: x, y1: y, x2: x + total, y2: y + altoArriba + PASILLO + altoAbajo },
    altoArriba,
    altoAbajo,
    anchoArriba: total - (escaleraAbajo ? 0 : caja),
    anchoAbajo: total - (escaleraAbajo ? caja : 0),
    escalera: conEscalera
      ? {
          x: x + total - caja + 10,
          y: escaleraAbajo ? y + altoArriba + PASILLO + fondo - largo - 5 : y + 5,
          ancho: caja - 15,
          alto: largo,
          // El descanso queda contra el muro exterior.
          giro: escaleraAbajo ? 2 : 0,
        }
      : null,
  }
}

function acomodar(rs: Rectangulo[], c: Casco): Rectangulo[] {
  const [arriba, abajo] = dosFilas(rs, c.escalera ? CAJA_ESCALERA : 0)
  const { x1, y1 } = c.contorno
  return [
    ...enFila(arriba, x1, y1, c.anchoArriba, c.altoArriba),
    ...enFila(abajo, x1, y1 + c.altoArriba + PASILLO, c.anchoAbajo, c.altoAbajo),
  ]
}

/** Bordes casi alineados pasan a la misma línea. */
function unir(valores: number[]): (v: number) => number {
  const lineas = new Map<number, number>()
  let grupo: number[] = []
  const cerrar = () => {
    const centro = Math.round((grupo[0] + grupo[grupo.length - 1]) / 2)
    grupo.forEach((v) => lineas.set(v, centro))
    grupo = []
  }
  for (const v of [...new Set(valores)].sort((a, b) => a - b)) {
    if (grupo.length && v - grupo[0] > UNION) cerrar()
    grupo.push(v)
  }
  if (grupo.length) cerrar()
  return (v) => lineas.get(v) ?? v
}

/** Tramos sobre una misma línea, unidos donde se tocan: dos ambientes vecinos comparten un solo muro. */
function tramosPorLinea(tramos: [linea: number, desde: number, hasta: number][]) {
  const lineas = new Map<number, [number, number][]>()
  for (const [linea, a, b] of [...tramos].sort((p, q) => p[1] - q[1])) {
    const l = lineas.get(linea) ?? []
    const ultimo = l[l.length - 1]
    if (ultimo && a <= ultimo[1]) ultimo[1] = Math.max(ultimo[1], b)
    else l.push([a, b])
    lineas.set(linea, l)
  }
  return [...lineas].flatMap(([linea, l]) => l.map(([a, b]) => ({ linea, a, b })))
}

interface Borrador {
  piso: PisoPorGenerar
  contorno: Contorno
  cuartos: Contorno[]
  dibujo: Dibujo
}

/** Contorno, divisiones, una puerta por ambiente hacia el pasillo, ventanas hacia afuera y entrada; sin la escalera. */
function construir(piso: PisoPorGenerar, casco: Casco | null): Borrador {
  const lugares = piso.acomodar && casco ? acomodar(piso.ambientes, casco) : null
  const base = lugares ?? piso.ambientes
  const ux = unir(base.flatMap((r) => [r.x, r.x + r.ancho]))
  const uy = unir(base.flatMap((r) => [r.y, r.y + r.alto]))
  const cuartos = base.map((r) => ({ x1: ux(r.x), y1: uy(r.y), x2: ux(r.x + r.ancho), y2: uy(r.y + r.alto) }))
  const c = lugares
    ? casco!.contorno
    : {
        x1: Math.min(...cuartos.map((r) => r.x1)),
        y1: Math.min(...cuartos.map((r) => r.y1)),
        x2: Math.max(...cuartos.map((r) => r.x2)),
        y2: Math.max(...cuartos.map((r) => r.y2)),
      }

  let id = 0
  const muro = (x1: number, y1: number, x2: number, y2: number, exterior: boolean): Muro => ({ id: ++id, x1, y1, x2, y2, exterior })
  const muros = [
    muro(c.x1, c.y1, c.x2, c.y1, true),
    muro(c.x1, c.y2, c.x2, c.y2, true),
    muro(c.x1, c.y1, c.x1, c.y2, true),
    muro(c.x2, c.y1, c.x2, c.y2, true),
    ...tramosPorLinea(cuartos.flatMap((r) => [[r.y1, r.x1, r.x2] as [number, number, number], [r.y2, r.x1, r.x2]]))
      .filter((t) => t.linea !== c.y1 && t.linea !== c.y2)
      .map((t) => muro(t.a, t.linea, t.b, t.linea, false)),
    ...tramosPorLinea(cuartos.flatMap((r) => [[r.x1, r.y1, r.y2] as [number, number, number], [r.x2, r.y1, r.y2]]))
      .filter((t) => t.linea !== c.x1 && t.linea !== c.x2)
      .map((t) => muro(t.linea, t.a, t.linea, t.b, false)),
  ]
  let d: Dibujo = { mostrar_fondo: false, muros, aberturas: [], escaleras: [] }

  const ocupado = (p: Punto) => cuartos.some((r) => p.x > r.x1 && p.x < r.x2 && p.y > r.y1 && p.y < r.y2)
  const dentro = (p: Punto) => p.x > c.x1 && p.x < c.x2 && p.y > c.y1 && p.y < c.y2
  const poner = (tipo: 'puerta' | 'ventana', p: Punto, ancho: number, giro = 0): boolean => {
    const cerca = muroCercano(d.muros, p, 2)
    const nueva = cerca && encajar(d, cerca.muro, { id: siguienteId(d), tipo, centro: cerca.centro, ancho, giro })
    if (nueva) d = { ...d, aberturas: [...d.aberturas, nueva] }
    return !!nueva
  }

  /** Cada lado de un cuarto: un punto a lo largo y el de afuera, y hacia dónde gira la puerta para abrir adentro. */
  const lados = (r: (typeof cuartos)[number]) => [
    { largo: r.x2 - r.x1, en: (t: number) => ({ x: r.x1 + t, y: r.y2 }), n: { x: 0, y: 1 }, giro: 0 },
    { largo: r.x2 - r.x1, en: (t: number) => ({ x: r.x1 + t, y: r.y1 }), n: { x: 0, y: -1 }, giro: 2 },
    { largo: r.y2 - r.y1, en: (t: number) => ({ x: r.x2, y: r.y1 + t }), n: { x: 1, y: 0 }, giro: 2 },
    { largo: r.y2 - r.y1, en: (t: number) => ({ x: r.x1, y: r.y1 + t }), n: { x: -1, y: 0 }, giro: 0 },
  ]
  const fuera = (p: Punto, n: Punto, k: number) => ({ x: p.x + n.x * k, y: p.y + n.y * k })

  for (const r of cuartos) {
    // Primero hacia el pasillo; si no da a ninguno, hacia el ambiente vecino y, si está solo, hacia afuera.
    const opciones = lados(r).flatMap((l) =>
      [l.largo - 45, l.largo / 2, 45]
        .filter((t) => t >= 25 && t <= l.largo - 25)
        .map((t) => {
          const p = l.en(Math.round(t))
          const [a, b] = [fuera(p, l.n, 30), fuera(p, l.n, 60)]
          const orden = dentro(a) && !ocupado(a) ? (dentro(b) && !ocupado(b) ? 0 : 1) : dentro(a) ? 2 : 3
          return { p, giro: l.giro, orden }
        }),
    )
    opciones.sort((a, b) => a.orden - b.orden)
    opciones.some((x) => poner('puerta', x.p, ANCHO_INICIAL.puerta, x.giro))

    for (const l of lados(r)) {
      if (dentro(fuera(l.en(l.largo / 2), l.n, 5))) continue
      const cuantas = Math.max(1, Math.round(l.largo / 260))
      for (let i = 0; i < cuantas; i++) poner('ventana', l.en((l.largo * (i + 0.5)) / cuantas), Math.min(ANCHO_INICIAL.ventana, Math.round(l.largo * 0.4)))
    }
  }

  if (piso.entrada) {
    // Donde un espacio libre (el pasillo) llega al contorno.
    const bordes = [
      { largo: c.y2 - c.y1, en: (t: number) => ({ x: c.x1, y: c.y1 + t }), n: { x: 1, y: 0 }, giro: 0 },
      { largo: c.x2 - c.x1, en: (t: number) => ({ x: c.x1 + t, y: c.y2 }), n: { x: 0, y: -1 }, giro: 0 },
      { largo: c.y2 - c.y1, en: (t: number) => ({ x: c.x2, y: c.y1 + t }), n: { x: -1, y: 0 }, giro: 2 },
      { largo: c.x2 - c.x1, en: (t: number) => ({ x: c.x1 + t, y: c.y1 }), n: { x: 0, y: 1 }, giro: 2 },
    ]
    const libre = (l: (typeof bordes)[number], t: number) => [-30, 0, 30].every((k) => t + k > 0 && t + k < l.largo && !ocupado(fuera(l.en(t + k), l.n, 25)))
    bordes.some((l) => {
      const libres = Array.from({ length: Math.floor(l.largo / 5) }, (_, i) => i * 5).filter((t) => libre(l, t))
      if (!libres.length) return false
      // El centro del primer espacio libre.
      const fin = libres.findIndex((t, i) => libres[i + 1] !== t + 5)
      return poner('puerta', l.en(cinco((libres[0] + libres[fin]) / 2)), ANCHO_ENTRADA, l.giro)
    })
  }

  if (lugares) {
    const porFila = Math.max(1, Math.floor((c.x2 - c.x1 - 60) / 90))
    d.posiciones = {
      ambientes: lugares,
      // Los equipos de las áreas comunes pasan al pasillo.
      dispositivos: piso.comunes.map((e, i): Lugar => ({ id: e.id, x: c.x1 + 60 + (i % porFila) * 90, y: c.y1 + casco!.altoArriba + 20 })),
    }
  }
  return { piso, contorno: c, cuartos, dibujo: d }
}

/** La escalera cabe ahí sin pisar ambientes ni tapar puertas o equipos del pasillo. */
function cabe(e: Omit<Escalera, 'id'>, { piso, contorno: c, cuartos, dibujo }: Borrador): boolean {
  if (e.x < c.x1 || e.y < c.y1 || e.x + e.ancho > c.x2 || e.y + e.alto > c.y2) return false
  const pisa = (x1: number, y1: number, x2: number, y2: number) => e.x < x2 && e.x + e.ancho > x1 && e.y < y2 && e.y + e.alto > y1
  if (cuartos.some((r) => pisa(r.x1 - 5, r.y1 - 5, r.x2 + 5, r.y2 + 5))) return false
  const equipos = dibujo.posiciones?.dispositivos ?? piso.comunes
  if (equipos.some((q) => pisa(q.x - 6, q.y - 6, q.x + 70, q.y + 64))) return false
  return !dibujo.aberturas.some((a) => {
    const m = dibujo.muros.find((x) => x.id === a.muro)
    if (a.tipo !== 'puerta' || !m) return false
    const p = puntoEn(m, a.centro)
    return pisa(p.x - 40, p.y - 40, p.x + 40, p.y + 40)
  })
}

/** Un lugar junto al contorno que sirva para todos esos pisos, empezando por la derecha (la entrada suele quedar a la izquierda). */
function buscarEscalera(pisos: Borrador[]): Omit<Escalera, 'id'> | null {
  const c = pisos[0].contorno
  for (const [ancho, alto] of [
    [80, 140],
    [140, 80],
    [70, 110],
    [110, 70],
  ]) {
    const [derecha, abajo] = [c.x2 - ancho - 8, c.y2 - alto - 8]
    for (let x = derecha; x >= c.x1 + 8; x -= 10)
      for (let y = abajo; y >= c.y1 + 8; y -= 10) {
        if (x !== derecha && y !== abajo && x >= c.x1 + 18 && y >= c.y1 + 18) continue
        // El descanso va contra el muro exterior y los peldaños empiezan hacia el pasillo.
        const giro = ancho > alto ? (x + ancho / 2 > (c.x1 + c.x2) / 2 ? 1 : 3) : y + alto / 2 > (c.y1 + c.y2) / 2 ? 2 : 0
        const e = { x: Math.round(x), y: Math.round(y), ancho, alto, giro }
        if (pisos.every((p) => cabe(e, p))) return e
      }
  }
  return null
}

/**
 * Planos de los pisos de un edificio a partir de sus ambientes, con la escalera en el mismo lugar en todos.
 * Lo que el sistema no sabe (medidas y lugares reales) se corrige en el editor.
 */
export function generarPlanos(pisos: PisoPorGenerar[], conEscalera: boolean): Map<number, { dibujo: Dibujo; sinEscalera: boolean }> {
  const casco = cascoDe(pisos, conEscalera)
  const borradores = pisos.filter((p) => p.generar && p.ambientes.length).map((p) => construir(p, casco))
  const escaleras = new Map<number, Omit<Escalera, 'id'>>()
  if (conEscalera) {
    for (const acomodados of [true, false]) {
      const grupo = borradores.filter((b) => b.piso.acomodar === acomodados)
      if (!grupo.length) continue
      // Primero, donde ya está en los pisos que se quedan como están.
      const conocidas = pisos.filter((p) => !p.generar && p.acomodar === acomodados).flatMap((p) => p.dibujo?.escaleras ?? [])
      const comun = conocidas.find((e) => grupo.every((b) => cabe(e, b))) ?? (acomodados ? casco!.escalera : buscarEscalera(grupo))
      for (const b of grupo) {
        const e = comun ?? conocidas.find((k) => cabe(k, b)) ?? buscarEscalera([b])
        if (e) escaleras.set(b.piso.id, e)
      }
    }
  }
  return new Map(
    borradores.map(({ piso, dibujo }) => {
      const e = escaleras.get(piso.id)
      return [piso.id, { dibujo: e ? { ...dibujo, escaleras: [{ ...e, id: siguienteId(dibujo) }] } : dibujo, sinEscalera: conEscalera && !e }]
    }),
  )
}
