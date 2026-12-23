import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'
import type { Dibujo } from './dibujo'

export interface ContenedorAmbiente {
  id: number
  nombre: string
  codigo: string | null
  tipo: string
  x: number
  y: number
  ancho: number
  alto: number
  /** Incluye los montados en racks: se muestra al alejar el zoom. */
  dispositivos_count: number
}

export type CapaPlano = 'red' | 'equipos' | 'puntos' | 'racks'

/** Dispositivo dibujado en el plano (RF-35): relativo a su ambiente, o al lienzo si está en el área común. */
export interface DispositivoPlano {
  id: number
  nombre: string
  codigo_interno: string
  estado: EstadoDispositivo
  ambiente_id: number
  en_area_comun: boolean
  x: number | null
  y: number | null
  tipo: { nombre: string; icono: string }
  capa: CapaPlano
  montados_count: number | null
}

/** Plano de un piso (RF-07, RF-34). */
export interface Plano {
  piso: {
    id: number
    nombre: string
    nivel: number
    edificio: { id: number; nombre: string }
    sede: { id: number; nombre: string }
  }
  version: number
  tiene_fondo: boolean
  /** Posición y ancho de la imagen de fondo (sin ancho: tamaño natural); el alto sigue la proporción. */
  fondo: { x: number; y: number; ancho: number | null } | null
  /** Muros, puertas, ventanas y escaleras dibujados en el sistema. */
  dibujo: Dibujo | null
  dibujo_version: number
  /** Ambiente "Áreas comunes": el lienzo del piso. */
  area_comun_id: number | null
  ambientes: ContenedorAmbiente[]
  dispositivos: DispositivoPlano[]
  capas: Record<CapaPlano, string>
  puede_editar: boolean
}

export interface PosicionDispositivo {
  id: number
  x: number
  y: number
}

export interface DisposicionContenedor {
  id: number
  x: number
  y: number
  ancho: number
  alto: number
}
