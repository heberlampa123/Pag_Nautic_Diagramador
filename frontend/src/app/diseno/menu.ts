import type { LucideIcon } from 'lucide-react'
import {
  Building2,
  Cable,
  ClipboardList,
  FileSpreadsheet,
  History,
  House,
  Library,
  Network,
  Router,
  Waypoints,
  ShieldCheck,
  UsersRound,
} from 'lucide-react'
import type { CodigoPermiso } from '@/funcionalidades/seguridad/tipos'

interface OpcionMenu {
  titulo: string
  ruta: string
  icono: LucideIcon
  /** Basta con uno de estos permisos; sin permiso la ve cualquier usuario. */
  permiso?: CodigoPermiso | CodigoPermiso[]
}

interface GrupoMenu {
  titulo: string
  opciones: OpcionMenu[]
}

/** Menú principal. Cada opción se muestra solo si el usuario tiene su permiso. */
export const MENU: GrupoMenu[] = [
  {
    titulo: 'General',
    opciones: [{ titulo: 'Inicio', ruta: '/', icono: House }],
  },
  {
    titulo: 'Inventario',
    opciones: [
      { titulo: 'Dispositivos', ruta: '/dispositivos', icono: Router, permiso: ['consultas.ver', 'consultas.institucion'] },
      { titulo: 'Importación', ruta: '/importacion', icono: FileSpreadsheet, permiso: 'importacion.ejecutar' },
    ],
  },
  {
    titulo: 'Topologías',
    opciones: [
      { titulo: 'Topología física', ruta: '/topologia-fisica', icono: Cable, permiso: ['consultas.ver', 'consultas.institucion'] },
      {
        titulo: 'Topología lógica',
        ruta: '/topologia-logica',
        icono: Network,
        permiso: ['consultas.ver', 'consultas.institucion'],
      },
      { titulo: 'Redes IP', ruta: '/redes-ip', icono: Waypoints, permiso: ['consultas.ver', 'consultas.institucion'] },
    ],
  },
  {
    titulo: 'Infraestructura',
    opciones: [
      { titulo: 'Sedes y ambientes', ruta: '/infraestructura', icono: Building2, permiso: ['consultas.ver', 'consultas.institucion'] },
      { titulo: 'Unidades y custodios', ruta: '/organizacion', icono: UsersRound, permiso: 'organizacion.gestionar' },
    ],
  },
  {
    titulo: 'Consultas',
    opciones: [
      { titulo: 'Reportes', ruta: '/reportes', icono: ClipboardList, permiso: ['consultas.ver', 'consultas.institucion'] },
      { titulo: 'Auditoría', ruta: '/auditoria', icono: History, permiso: 'auditoria.ver' },
    ],
  },
  {
    titulo: 'Administración',
    opciones: [
      { titulo: 'Usuarios y roles', ruta: '/seguridad', icono: ShieldCheck, permiso: 'seguridad.gestionar' },
      { titulo: 'Catálogos', ruta: '/catalogo', icono: Library, permiso: ['catalogo.gestionar', 'modelos.validar'] },
    ],
  },
]

export const OPCIONES_MENU = MENU.flatMap((g) => g.opciones)
