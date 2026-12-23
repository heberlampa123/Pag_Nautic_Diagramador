import { useState } from 'react'

const CLAVE = 'nautic:cables-por-canaleta'

/** Cómo se dibujan los cables en la topología física: directos o por canaleta (se recuerda en este navegador). */
export function useCablesPorCanaleta(): [boolean, (v: boolean) => void] {
  const [valor, setValor] = useState(() => localStorage.getItem(CLAVE) === '1')
  return [
    valor,
    (v: boolean) => {
      localStorage.setItem(CLAVE, v ? '1' : '0')
      setValor(v)
    },
  ]
}

/** «Mostrar interfaces» en la topología lógica: el nombre del puerto en cada extremo del enlace. */
export function useMostrarInterfaces(): [boolean, (v: boolean) => void] {
  const clave = 'nautic:mostrar-interfaces'
  const [valor, setValor] = useState(() => localStorage.getItem(clave) === '1')
  return [
    valor,
    (v: boolean) => {
      localStorage.setItem(clave, v ? '1' : '0')
      setValor(v)
    },
  ]
}

/** Alcanza para ubicarse sin tapar el dibujo en pantallas chicas. */
export const TAMANO_MINIMAPA = { width: 150, height: 112 }
