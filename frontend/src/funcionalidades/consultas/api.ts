import { api } from '@/api/cliente'
import type { EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'

interface ResultadoBusqueda {
  dispositivos: {
    id: number
    nombre: string
    codigo_interno: string
    codigo_patrimonial: string | null
    icono: string
    estado: EstadoDispositivo
    ubicacion: string
  }[]
  ambientes: { id: number; nombre: string; piso_id: number; ubicacion: string; dispositivos: number }[]
}

export const buscarGlobal = (q: string) => api.get<{ data: ResultadoBusqueda }>('/busqueda', { params: { q } }).then((r) => r.data.data)
