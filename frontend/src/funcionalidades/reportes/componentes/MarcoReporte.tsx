import type { ReactNode } from 'react'
import { Boxes, EthernetPort, History, Network, ShieldCheck } from 'lucide-react'
import { BotonExportar } from '@/componentes/comunes/BotonExportar'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { PestanasPagina } from '@/componentes/comunes/PestanasPagina'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { FiltrosLugar, type Lugar } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import type { FiltrosReporte, NombreReporte } from '../tipos'

const PESTANAS = [
  { ruta: '/reportes', texto: 'Inventario', icono: Boxes },
  { ruta: '/reportes/puertos', texto: 'Puertos', icono: EthernetPort },
  { ruta: '/reportes/redes', texto: 'Direcciones IP', icono: Network },
  { ruta: '/reportes/movimientos', texto: 'Movimientos', icono: History },
  { ruta: '/reportes/garantias', texto: 'Garantías', icono: ShieldCheck },
]

interface Props {
  reporte: NombreReporte
  descripcion: string
  filtros: FiltrosReporte
  alFiltrar: (cambio: Lugar & { buscar?: string }) => void
  /** Sin filtros elegidos no se muestra «Limpiar filtros». */
  alLimpiar?: (() => void) | false
  marcador: string
  /** Filtros propios del reporte, junto al buscador; `columnas`, el ancho de cada uno. */
  extra?: ReactNode
  columnas?: string
  children: ReactNode
}

/** Lo común de los reportes: pestañas, exportación, buscador y lugar. Lo que se exporta es lo que se ve. */
export function MarcoReporte({ reporte, descripcion, filtros, alFiltrar, alLimpiar, marcador, extra, columnas = '', children }: Props) {
  return (
    <>
      <EncabezadoPagina titulo="Reportes" descripcion={descripcion}>
        <BotonExportar url={`/reportes/${reporte}/exportar`} filtros={{ ...filtros, page: null }} />
      </EncabezadoPagina>
      <PestanasPagina nombre="Reportes" pestanas={PESTANAS} />

      <div className={`mb-3 grid items-start gap-3 ${columnas}`}>
        <div className="grid gap-2">
          <Label htmlFor="buscar">Buscar</Label>
          <Input id="buscar" placeholder={marcador} value={filtros.buscar} onChange={(e) => alFiltrar({ buscar: e.target.value })} />
        </div>
        {extra}
      </div>
      <FiltrosLugar valor={filtros} alCambiar={alFiltrar} />
      {alLimpiar && (
        <div className="mb-3 flex justify-end">
          <Button variant="outline" size="sm" onClick={alLimpiar}>
            Limpiar filtros
          </Button>
        </div>
      )}
      {children}
    </>
  )
}
