/** Para buscar sin distinguir mayúsculas ni tildes. */
export const simple = (texto: string) =>
  texto
    .normalize('NFD')
    .replace(/\p{M}/gu, '')
    .toLowerCase()

/** «1 equipo», «3 equipos». */
export const contar = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`
