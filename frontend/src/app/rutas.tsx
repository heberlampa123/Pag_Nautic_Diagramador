import { lazy } from 'react'
import { createBrowserRouter, Navigate, useParams } from 'react-router-dom'
import { PaginaError, PaginaNoEncontrada } from '@/componentes/comunes/PaginasEstado'
import { RutaConPermiso } from '@/funcionalidades/seguridad/componentes/RutaConPermiso'
import { RutaInvitado, RutaProtegida } from '@/funcionalidades/seguridad/componentes/RutasSesion'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import PaginaCambiarPassword from '@/funcionalidades/seguridad/paginas/PaginaCambiarPassword'
import PaginaInicioSesion from '@/funcionalidades/seguridad/paginas/PaginaInicioSesion'
import type { Clase } from '@/hooks/useDetalle'
import { DisenoPrincipal } from './diseno/DisenoPrincipal'
import PaginaInicio from './PaginaInicio'

// Cada pantalla se descarga al abrirla.
const PaginaCategorias = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaCategorias'))
const PaginaMarcas = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaMarcas'))
const PaginaModelos = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaModelos'))
const PaginaImportacion = lazy(() => import('@/funcionalidades/importacion/paginas/PaginaImportacion'))
const PaginaModelosPorRevisar = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaModelosPorRevisar'))
const PaginaNomenclatura = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaNomenclatura'))
const PaginaTipos = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaTipos'))
const PaginaTiposCable = lazy(() => import('@/funcionalidades/catalogo/paginas/PaginaTiposCable'))
const PaginaDispositivos = lazy(() => import('@/funcionalidades/dispositivos/paginas/PaginaDispositivos'))
const PaginaAuditoria = lazy(() => import('@/funcionalidades/auditoria/paginas/PaginaAuditoria'))
const PaginaReporteInventario = lazy(() => import('@/funcionalidades/reportes/paginas/PaginaInventario'))
const PaginaReportePuertos = lazy(() => import('@/funcionalidades/reportes/paginas/PaginaPuertos'))
const PaginaReporteRedes = lazy(() => import('@/funcionalidades/reportes/paginas/PaginaRedes'))
const PaginaReporteMovimientos = lazy(() => import('@/funcionalidades/reportes/paginas/PaginaMovimientos'))
const PaginaReporteGarantias = lazy(() => import('@/funcionalidades/reportes/paginas/PaginaGarantias'))
const PaginaCustodios = lazy(() => import('@/funcionalidades/organizacion/paginas/PaginaCustodios'))
const PaginaUnidades = lazy(() => import('@/funcionalidades/organizacion/paginas/PaginaUnidades'))
const PaginaLugares = lazy(() => import('@/funcionalidades/infraestructura/paginas/PaginaLugares'))
const PaginaRedesIp = lazy(() => import('@/funcionalidades/redes/paginas/PaginaRedesIp'))
const PaginaPlano = lazy(() => import('@/funcionalidades/planos/paginas/PaginaPlano'))
const PaginaMapaEdificio = lazy(() => import('@/funcionalidades/mapa/paginas/PaginaMapaEdificio'))
const PaginaPermisosExcepcionales = lazy(() => import('@/funcionalidades/seguridad/administracion/paginas/PaginaPermisosExcepcionales'))
const PaginaRoles = lazy(() => import('@/funcionalidades/seguridad/administracion/paginas/PaginaRoles'))
const PaginaUsuarios = lazy(() => import('@/funcionalidades/seguridad/administracion/paginas/PaginaUsuarios'))

/** Las páginas antiguas de un usuario, rol, tipo o modelo abren su lista con los detalles. */
function AbrirDetalle({ ruta, clase }: { ruta: string; clase: Clase }) {
  const id = Number(useParams().id)
  return <Navigate to={id > 0 ? `${ruta}?detalle=${clase}-${id}` : ruta} replace />
}

/** Quien solo revisa modelos no gestiona el resto del catálogo. */
function InicioCatalogo() {
  return useTienePermiso()('catalogo.gestionar') ? <PaginaTipos /> : <Navigate to="/catalogo/revision" replace />
}

/** Las direcciones antiguas de la ficha abren el inventario con sus detalles. */
function AbrirFicha() {
  const id = Number(useParams().id)
  return id > 0 ? <Navigate to={`/dispositivos?ficha=${id}`} replace /> : <PaginaNoEncontrada />
}

export const rutas = createBrowserRouter([
  {
    element: <RutaInvitado />,
    children: [{ path: '/iniciar-sesion', element: <PaginaInicioSesion /> }],
  },
  {
    element: <RutaProtegida />,
    children: [
      { path: '/cambiar-password', element: <PaginaCambiarPassword /> },
      {
        element: <DisenoPrincipal />,
        // El error de una pantalla se muestra dentro del diseño, con el menú.
        children: [
          {
            errorElement: <PaginaError />,
            children: [
          { path: '/', element: <PaginaInicio /> },
          ...[
            { path: '/seguridad', element: <PaginaUsuarios /> },
            { path: '/seguridad/usuarios', element: <Navigate to="/seguridad" replace /> },
            { path: '/seguridad/usuarios/:id', element: <AbrirDetalle ruta="/seguridad" clase="usuario" /> },
            { path: '/seguridad/roles', element: <PaginaRoles /> },
            { path: '/seguridad/roles/:id', element: <AbrirDetalle ruta="/seguridad/roles" clase="rol" /> },
            { path: '/seguridad/permisos-excepcionales', element: <PaginaPermisosExcepcionales /> },
          ].map((r) => ({ ...r, element: <RutaConPermiso permiso="seguridad.gestionar">{r.element}</RutaConPermiso> })),
          ...['/topologia-fisica', '/topologia-fisica/:id'].map((path) => ({
            path,
            element: (
              <RutaConPermiso permiso={['consultas.ver', 'consultas.institucion']}>
                <PaginaMapaEdificio />
              </RutaConPermiso>
            ),
          })),
          // Topología lógica: el mismo navegador del edificio con la vista lógica (RF-25).
          ...['/topologia-logica', '/topologia-logica/:id'].map((path) => ({
            path,
            element: (
              <RutaConPermiso permiso={['consultas.ver', 'consultas.institucion']}>
                <PaginaMapaEdificio logica />
              </RutaConPermiso>
            ),
          })),
          {
            path: '/redes-ip',
            element: (
              <RutaConPermiso permiso={['consultas.ver', 'consultas.institucion']}>
                <PaginaRedesIp />
              </RutaConPermiso>
            ),
          },
          // Páginas antiguas del diagrama de un ambiente: por si quedó algún enlace guardado.
          { path: '/topologia/ambientes/:id/logico', element: <Navigate to="/topologia-logica" replace /> },
          { path: '/topologia/ambientes/:id', element: <Navigate to="/topologia-fisica" replace /> },
          {
            path: '/infraestructura/piso/:id/plano',
            element: (
              <RutaConPermiso permiso={['consultas.ver', 'consultas.institucion']}>
                <PaginaPlano />
              </RutaConPermiso>
            ),
          },
          ...['/infraestructura', '/infraestructura/:nivel/:id'].map((path) => ({
            path,
            element: (
              <RutaConPermiso permiso={['consultas.ver', 'consultas.institucion']}>
                <PaginaLugares />
              </RutaConPermiso>
            ),
          })),
          ...[
            { path: '/organizacion', element: <PaginaUnidades /> },
            { path: '/organizacion/custodios', element: <PaginaCustodios /> },
          ].map((r) => ({ ...r, element: <RutaConPermiso permiso="organizacion.gestionar">{r.element}</RutaConPermiso> })),
          ...[
            { path: '/catalogo/categorias', element: <PaginaCategorias /> },
            { path: '/catalogo/tipos/:id', element: <AbrirDetalle ruta="/catalogo" clase="tipo" /> },
            { path: '/catalogo/marcas', element: <PaginaMarcas /> },
            { path: '/catalogo/modelos', element: <PaginaModelos /> },
            { path: '/catalogo/modelos/:id', element: <AbrirDetalle ruta="/catalogo/modelos" clase="modelo" /> },
            { path: '/catalogo/nomenclatura', element: <PaginaNomenclatura /> },
            { path: '/catalogo/tipos-cable', element: <PaginaTiposCable /> },
          ].map((r) => ({ ...r, element: <RutaConPermiso permiso="catalogo.gestionar">{r.element}</RutaConPermiso> })),
          {
            path: '/catalogo',
            element: (
              <RutaConPermiso permiso={['catalogo.gestionar', 'modelos.validar']}>
                <InicioCatalogo />
              </RutaConPermiso>
            ),
          },
          {
            path: '/importacion',
            element: (
              <RutaConPermiso permiso="importacion.ejecutar">
                <PaginaImportacion />
              </RutaConPermiso>
            ),
          },
          {
            path: '/catalogo/revision',
            element: (
              <RutaConPermiso permiso="modelos.validar">
                <PaginaModelosPorRevisar />
              </RutaConPermiso>
            ),
          },
          ...[
            { path: '/dispositivos', element: <PaginaDispositivos /> },
            { path: '/dispositivos/:id', element: <AbrirFicha /> },
            { path: '/reportes', element: <PaginaReporteInventario /> },
            { path: '/reportes/puertos', element: <PaginaReportePuertos /> },
            { path: '/reportes/redes', element: <PaginaReporteRedes /> },
            { path: '/reportes/movimientos', element: <PaginaReporteMovimientos /> },
            { path: '/reportes/garantias', element: <PaginaReporteGarantias /> },
          ].map((r) => ({
            ...r,
            element: <RutaConPermiso permiso={['consultas.ver', 'consultas.institucion']}>{r.element}</RutaConPermiso>,
          })),
          ...(['cambios', 'accesos'] as const).map((grupo) => ({
            path: grupo === 'cambios' ? '/auditoria' : '/auditoria/accesos',
            element: (
              <RutaConPermiso permiso="auditoria.ver">
                <PaginaAuditoria key={grupo} grupo={grupo} />
              </RutaConPermiso>
            ),
          })),
          { path: '*', element: <PaginaNoEncontrada /> },
            ],
          },
        ],
      },
    ],
  },
])
