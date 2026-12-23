import { PestanasPagina } from '@/componentes/comunes/PestanasPagina'
import { EXCEPCIONAL, ROL, USUARIO } from '../estilos'

const PESTANAS = [
  { ruta: '/seguridad', texto: 'Usuarios', icono: USUARIO.icono },
  { ruta: '/seguridad/roles', texto: 'Roles', icono: ROL.icono },
  { ruta: '/seguridad/permisos-excepcionales', texto: 'Permisos excepcionales', icono: EXCEPCIONAL.icono },
]

export const PestanasSeguridad = () => <PestanasPagina nombre="Usuarios y roles" pestanas={PESTANAS} />
