import { createContext } from 'react'

/** Avisa a la página que el plano cambió (al redimensionar o mover algo dentro de un nodo). */
export const ContextoPlano = createContext<{ alCambiar: () => void }>({
  alCambiar: () => {},
})
