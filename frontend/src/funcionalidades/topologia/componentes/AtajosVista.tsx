import { useReactFlow, type FitViewOptions } from '@xyflow/react'
import { useAtajos } from '@/hooks/useAtajos'

/** Dentro de un dibujo: «+», «-» y «0» acercan, alejan y lo muestran entero, como los botones de la esquina. */
export function AtajosVista({ ajuste, alEncuadrar }: { ajuste?: FitViewOptions; alEncuadrar?: () => void }) {
  const { zoomIn, zoomOut, fitView } = useReactFlow()
  useAtajos('Vista del dibujo', [
    { teclas: '+', texto: 'Acercar', accion: () => void zoomIn({ duration: 150 }) },
    { teclas: '-', texto: 'Alejar', accion: () => void zoomOut({ duration: 150 }) },
    { teclas: '0', texto: 'Ver todo el dibujo', accion: () => (alEncuadrar ? alEncuadrar() : void fitView({ duration: 200, ...ajuste })) },
  ])
  return null
}
