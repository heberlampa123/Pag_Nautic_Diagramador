import type { XYPosition } from '@xyflow/react'
import type { Plano } from './tipos'

export const CELDA = { ancho: 64, alto: 68 }

/** Los equipos sin posición guardada se acomodan en grilla dentro de su ambiente (o arriba del lienzo, si están en el área común). */
export function posicionInicial(plano: Plano, indice: Map<number, number>, ambienteId: number, enAreaComun: boolean): XYPosition {
  const i = indice.get(ambienteId) ?? 0
  indice.set(ambienteId, i + 1)
  if (enAreaComun) return { x: 40 + i * CELDA.ancho, y: -100 }
  const ancho = plano.ambientes.find((a) => a.id === ambienteId)?.ancho ?? 260
  const columnas = Math.max(1, Math.floor((ancho - 16) / CELDA.ancho))
  return { x: 8 + (i % columnas) * CELDA.ancho, y: 44 + Math.floor(i / columnas) * CELDA.alto }
}
