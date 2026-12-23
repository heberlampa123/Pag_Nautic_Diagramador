import { Pildora } from '@/componentes/comunes/Pildora'
import { ESTADOS_PERMISO } from '../estilos'
import type { EstadoPermisoExcepcional } from '../tipos'

export const EtiquetaPermiso = ({ estado }: { estado: EstadoPermisoExcepcional }) => (
  <Pildora tono={ESTADOS_PERMISO[estado].tono}>{ESTADOS_PERMISO[estado].texto}</Pildora>
)
