import { useState } from 'react'
import { Network } from 'lucide-react'
import { Link } from 'react-router-dom'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { TableCell } from '@/componentes/ui/table'
import { tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { SIN_LUGAR } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import { useDetalleUrl } from '@/hooks/useDetalleUrl'
import { useDiferido } from '@/hooks/useDiferido'
import { BarraUso } from '../componentes/BarraUso'
import { Indicadores } from '../componentes/Indicadores'
import { MarcoReporte } from '../componentes/MarcoReporte'
import { VentanaRed } from '../componentes/VentanaRed'
import { useReporte } from '../hooks'
import type { FiltrosReporte, ReporteRedes } from '../tipos'

const VACIO: FiltrosReporte = { buscar: '', ...SIN_LUGAR }

/** Direcciones usadas y libres de la red de cada router y de sus VLAN (RF-29). */
export default function PaginaRedes() {
  const [f, setF] = useState(VACIO)
  const { data, isPending, isError } = useReporte<ReporteRedes>('redes', { ...f, buscar: useDiferido(f.buscar) })
  const { abierto, abrir, cerrar, enlace } = useDetalleUrl('red')
  const elegida = data?.data.find((r) => r.id === abierto)
  const r = data?.resumen

  return (
    <MarcoReporte
      reporte="redes"
      descripcion="Direcciones usadas y libres en la red de cada router y de sus VLAN."
      filtros={f}
      alFiltrar={(cambio) => setF((d) => ({ ...d, ...cambio }))}
      alLimpiar={JSON.stringify(f) !== JSON.stringify(VACIO) && (() => setF(VACIO))}
      marcador="Nombre, código, serie o marca del router"
    >
      <Indicadores
        indicadores={[
          { id: 'redes', texto: 'Redes', valor: r?.redes, color: 'azul' },
          { id: 'capacidad', texto: 'Direcciones', valor: r?.capacidad, color: 'azul' },
          { id: 'usadas', texto: 'Usadas', valor: r?.usadas, color: 'verde' },
          { id: 'libres', texto: 'Libres', valor: r && r.capacidad - r.usadas, color: 'gris' },
        ]}
      />
      <TablaLista
        columnas={['Red', 'Router', 'Rango DHCP', 'Uso', 'Libres']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'Ningún router con red configurada con estos filtros.'}
      >
        {data?.data.map((x) => (
          <FilaLista key={x.id} abierta={x === elegida} alAbrir={() => abrir(x.id)}>
            <TableCell>
              <NombreFila
                icono={Network}
                tono={tonoDeTipo('router')}
                detalle={x.vlan ? `VLAN ${x.vlan.numero} ${x.vlan.nombre}` : 'Sin VLAN'}
                enlace={(className) => (
                  <Link to={enlace(x.id)} className={className}>
                    {x.red}
                  </Link>
                )}
              />
            </TableCell>
            <TableCell>
              {x.router.nombre}
              <span className="block text-xs text-muted-foreground">{x.puerta_enlace}</span>
            </TableCell>
            <TableCell>{x.dhcp ? `${x.dhcp.inicio} – ${x.dhcp.fin}` : 'Sin DHCP'}</TableCell>
            <TableCell>
              <BarraUso usados={x.usadas} total={x.capacidad} />
            </TableCell>
            <TableCell className="tabular-nums">{(x.capacidad - x.usadas).toLocaleString('es-BO')}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {elegida && <VentanaRed red={elegida} alCerrar={cerrar} />}
    </MarcoReporte>
  )
}
