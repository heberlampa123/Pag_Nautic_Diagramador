import { ESTADOS, type EstadoDispositivo } from '@/funcionalidades/dispositivos/tipos'
import type { ColorIndicador } from './componentes/Indicadores'

/** El color de cada estado, el mismo de su etiqueta en el inventario. */
export const COLOR_ESTADO: Record<EstadoDispositivo, { punto: ColorIndicador; barra: string }> = {
  en_uso: { punto: 'verde', barra: 'bg-emerald-500' },
  en_almacen: { punto: 'violeta', barra: 'bg-violet-500' },
  en_mantenimiento: { punto: 'ambar', barra: 'bg-amber-500' },
  averiado: { punto: 'rojo', barra: 'bg-red-500' },
  dado_de_baja: { punto: 'gris', barra: 'bg-muted-foreground/50' },
}

export const LISTA_ESTADOS = Object.keys(COLOR_ESTADO) as EstadoDispositivo[]
export const opcionesEstado = [{ value: '0', label: 'Todos' }, ...Object.entries(ESTADOS).map(([value, label]) => ({ value, label }))]
