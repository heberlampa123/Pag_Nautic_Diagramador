import { useEffect, useState } from 'react'

/** Devuelve el valor recién cuando deja de cambiar durante `ms` (ej. al escribir en un buscador). */
export function useDiferido<T>(valor: T, ms = 350): T {
  const [diferido, setDiferido] = useState(valor)

  useEffect(() => {
    const temporizador = setTimeout(() => setDiferido(valor), ms)
    return () => clearTimeout(temporizador)
  }, [valor, ms])

  return diferido
}
