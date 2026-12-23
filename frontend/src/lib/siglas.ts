/** Sigla del piso: PB, P1, P2… (o S1 en un sótano). */
export const siglaPiso = (nivel: number) => (nivel === 0 ? 'PB' : nivel < 0 ? `S${-nivel}` : `P${nivel}`)

/** Iniciales de las dos primeras palabras. */
export const sigla = (texto: string) =>
  texto
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]!.toUpperCase())
    .join('')

/** Número con dos dígitos: 01, 02… */
export const dos = (n: number) => String(n).padStart(2, '0')
