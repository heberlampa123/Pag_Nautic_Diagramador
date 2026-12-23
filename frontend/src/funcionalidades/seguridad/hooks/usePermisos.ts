import type { AsignacionRol, CodigoPermiso } from '../tipos'
import { useSesion } from './useSesion'

/** Indica si el usuario tiene alguno de los permisos dados (sin permiso requerido: true). */
export function useTienePermiso() {
  const { usuario } = useSesion()
  return (requeridos?: CodigoPermiso | CodigoPermiso[]) => {
    if (!requeridos) return true
    const lista = Array.isArray(requeridos) ? requeridos : [requeridos]
    return lista.some((codigo) => usuario?.permisos.includes(codigo))
  }
}

const NOMBRES_AMBITO = {
  institucion: 'Institución',
  sede: 'Sede',
  edificio: 'Edificio',
  piso: 'Piso',
  ambiente: 'Ambiente',
} as const

/** Texto del ámbito de una asignación, ej. "Edificio #7". */
export function describirAmbito({ ambito_tipo, ambito_id }: AsignacionRol) {
  return ambito_id ? `${NOMBRES_AMBITO[ambito_tipo]} #${ambito_id}` : NOMBRES_AMBITO[ambito_tipo]
}
