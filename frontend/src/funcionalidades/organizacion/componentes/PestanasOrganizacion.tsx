import { PestanasPagina } from '@/componentes/comunes/PestanasPagina'
import { CUSTODIO, UNIDAD } from '../estilos'

const PESTANAS = [
  { ruta: '/organizacion', texto: 'Unidades', icono: UNIDAD.icono },
  { ruta: '/organizacion/custodios', texto: 'Custodios', icono: CUSTODIO.icono },
]

export const PestanasOrganizacion = () => <PestanasPagina nombre="Unidades y custodios" pestanas={PESTANAS} />
