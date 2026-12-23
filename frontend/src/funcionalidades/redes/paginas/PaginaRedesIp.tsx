import { useState } from 'react'
import { AlertTriangle, Network } from 'lucide-react'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { BarraUso } from '@/funcionalidades/reportes/componentes/BarraUso'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { nombreVlan } from '@/funcionalidades/vlans/tipos'
import { useDetalle } from '@/hooks/useDetalle'
import { simple } from '@/lib/textos'
import { DetallesRed } from '../componentes/DetallesRed'
import { DialogoRed, type ModoRed } from '../componentes/DialogoRed'
import { usePlanRedes } from '../hooks'

/** Plan de redes IP: qué redes hay, quién usa cada IP y cuáles quedan libres o reservadas. */
export default function PaginaRedesIp() {
  const [buscar, setBuscar] = useState('')
  const [dialogo, setDialogo] = useState<ModoRed | null>(null)
  const { data, isPending, isError } = usePlanRedes()
  const { detalle, abrir, cerrar } = useDetalle()
  const puede = useTienePermiso()('direccionamiento.gestionar')

  const texto = simple(buscar.trim())
  const redes = data?.redes.filter((r) =>
    simple([r.red, r.puerta_enlace, r.descripcion, r.vlan && nombreVlan(r.vlan), ...r.routers.map((x) => x.nombre)].filter(Boolean).join(' ')).includes(texto),
  )

  return (
    <>
      <EncabezadoPagina titulo="Redes IP" descripcion="Las redes de la universidad, qué equipo usa cada IP y cuáles están libres o reservadas.">
        {puede && <Button onClick={() => setDialogo({ modo: 'registrar' })}>Registrar red</Button>}
      </EncabezadoPagina>

      {!!data?.sin_plan.length && (
        <section className="mb-4 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
          <h2 className="flex items-center gap-2 font-medium">
            <AlertTriangle className="size-4 text-amber-600 dark:text-amber-400" aria-hidden /> Redes en uso que faltan registrar
          </h2>
          <ul className="mt-2 grid gap-1.5">
            {data.sin_plan.map((r) => (
              <li key={`${r.red}-${r.router.id ?? r.router.nombre}-${r.vlan?.id}`} className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="font-mono">{r.red}</span>
                <span className="flex-1 text-muted-foreground">{[r.router.nombre, r.vlan && nombreVlan(r.vlan)].filter(Boolean).join(' · ')}</span>
                {puede && (
                  <Button size="sm" variant="outline" aria-label={`Registrar la red ${r.red}`} onClick={() => setDialogo({ modo: 'registrar', desde: r })}>
                    Registrar
                  </Button>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}

      <FiltrosLista buscar={buscar} alBuscar={setBuscar} marcador="Red, VLAN, router o para qué es" hayFiltros={buscar !== ''} alLimpiar={() => setBuscar('')} />

      <TablaLista
        columnas={['Red', 'VLAN', 'Puerta de enlace', 'IP ocupadas', 'Libres']}
        cargando={isPending}
        error={isError}
        vacio={redes?.length === 0 && (texto ? 'No hay redes con estos filtros.' : 'Todavía no hay redes registradas.')}
      >
        {redes?.map((r) => (
          <FilaLista key={r.id} abierta={detalle?.clase === 'red' && detalle.id === r.id} alAbrir={() => abrir('red', r.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                icono={Network}
                tono={tonoDeTipo('router')}
                detalle={r.descripcion}
                enlace={(className) => (
                  <EnlaceDetalle clase="red" id={r.id} className={className}>
                    {r.red}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell>
              {r.vlan ? (
                <span className="flex items-center gap-1.5">
                  <span className="size-3 shrink-0 rounded" style={{ background: r.vlan.color }} aria-hidden /> {nombreVlan(r.vlan)}
                </span>
              ) : (
                'Sin VLAN'
              )}
            </TableCell>
            <TableCell>
              {r.puerta_enlace ?? '—'}
              <span className="block text-xs text-muted-foreground">{r.routers.map((x) => x.nombre).join(', ') || 'Ningún router la usa'}</span>
              {r.avisos.length > 0 && (
                <span className="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400" title={r.avisos.join('\n')}>
                  <AlertTriangle className="size-3.5 shrink-0" aria-hidden /> No coincide con el router
                </span>
              )}
            </TableCell>
            <TableCell>
              <BarraUso usados={r.uso.total - r.uso.libres} total={r.uso.total} />
            </TableCell>
            <TableCell className="tabular-nums">{r.uso.libres.toLocaleString('es-BO')}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>

      <DialogoRed abierto={dialogo} alCerrar={() => setDialogo(null)} />
      {detalle?.clase === 'red' && <DetallesRed key={detalle.id} id={detalle.id} puede={puede} alCerrar={cerrar} />}
    </>
  )
}
