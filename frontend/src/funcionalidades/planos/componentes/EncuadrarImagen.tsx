import { useEffect } from 'react'
import { useInternalNode, useReactFlow } from '@xyflow/react'

/** La imagen de fondo llega después del plano: al medirse por primera vez, la vista se ajusta para mostrarla entera. */
export function EncuadrarImagen() {
  const { fitView } = useReactFlow()
  const lista = (useInternalNode('fondo')?.measured.height ?? 0) > 100
  useEffect(() => {
    if (lista) void fitView({ padding: 0.05, maxZoom: 1.2 })
  }, [lista, fitView])
  return null
}
