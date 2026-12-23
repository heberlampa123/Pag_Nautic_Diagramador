import type { EscenaEdificio } from './escena'

/**
 * Contrato de cualquier vista del edificio. Hoy lo cumple la vista 2D en SVG; una vista
 * 3D futura solo tiene que recibir estas mismas props para reemplazarla en la página.
 */
export interface PropsVistaEdificio {
  escena: EscenaEdificio
  nombre: string
  seleccion: number | null
  resaltado: number | null
  alSeleccionar: (pisoId: number | null) => void
  alAbrir: (pisoId: number) => void
}

import { useTema } from '@/app/tema'

/** Colores explícitos (no variables CSS) para que la imagen exportada se vea igual. De día, fachada clara. */
const PALETA = {
  fondo: '#f6f8fa',
  frente: '#e9edf2',
  techo: '#b8c2ce',
  borde: '#475569',
  vidrio: '#7ea9d1',
  marco: '#334155',
  losa: '#cbd3dd',
  puerta: '#64748b',
  texto: '#0f172a',
  seleccion: '#2563eb',
  tierra: '#a08a6c',
} as const

export type Paleta = { [K in keyof typeof PALETA]: string }

/** De noche (modo oscuro): fachada en penumbra y ventanas con luz cálida encendida. */
const PALETA_NOCHE: Paleta = {
  fondo: '#111827',
  frente: '#2a3445',
  techo: '#1c2433',
  borde: '#8a9ab3',
  vidrio: '#f4c96b',
  marco: '#0f1622',
  losa: '#3a4659',
  puerta: '#5b6b84',
  texto: '#e5eaf2',
  seleccion: '#60a5fa',
  tierra: '#3b3226',
}

/** Paleta del edificio según el tema. */
export function usePaleta(): Paleta {
  return useTema().tema === 'oscuro' ? PALETA_NOCHE : PALETA
}
