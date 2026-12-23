import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { useDiferido } from '@/hooks/useDiferido'
import { DialogoCustodio, type ModoCustodio } from '../componentes/DialogoCustodio'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { EtiquetaActivo } from '../componentes/EstadoActivo'
import { PestanasOrganizacion } from '../componentes/PestanasOrganizacion'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { useDetalle } from '@/hooks/useDetalle'
import { CUSTODIO, ESTADOS } from '../estilos'
import { useArbolUnidades, useCustodios } from '../hooks'
import type { Estado, FiltrosCustodios } from '../tipos'

const TODAS = '0'
const VACIO: FiltrosCustodios = { buscar: '', unidad_id: null, estado: 'activos', page: 1 }

/** Funcionarios custodios (RN-38): se desactivan cuando se desvinculan. */
export default function PaginaCustodios() {
  const [f, setF] = useState(VACIO)
  const [dialogo, setDialogo] = useState<ModoCustodio | null>(null)
  const buscar = useDiferido(f.buscar)
  const { data, isPending, isError } = useCustodios({ ...f, buscar })
  const { arbol } = useArbolUnidades('todos')
  const { detalle, abrir } = useDetalle()
  const filtrar = (cambio: Partial<FiltrosCustodios>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const hayFiltros = f.buscar !== '' || f.unidad_id !== null || f.estado !== VACIO.estado

  return (
    <>
      <EncabezadoPagina titulo="Unidades y custodios" descripcion="Funcionarios a cargo de los dispositivos.">
        <Button onClick={() => setDialogo({ modo: 'registrar', unidadId: f.unidad_id })}>Registrar custodio</Button>
      </EncabezadoPagina>
      <PestanasOrganizacion />

      <FiltrosLista buscar={f.buscar} alBuscar={(b) => filtrar({ buscar: b })} marcador="Nombre o cargo" hayFiltros={hayFiltros} alLimpiar={() => setF(VACIO)}>
        <CampoSeleccion
          id="unidad"
          etiqueta="Unidad"
          items={[{ value: TODAS, label: 'Todas' }, ...(arbol ?? []).map((u) => ({ value: String(u.id), label: u.ruta }))]}
          valor={String(f.unidad_id ?? TODAS)}
          alCambiar={(v) => filtrar({ unidad_id: v === TODAS ? null : Number(v) })}
        />
        <CampoSeleccion id="estado" etiqueta="Estado" items={ESTADOS} valor={f.estado} alCambiar={(e) => filtrar({ estado: e as Estado })} />
      </FiltrosLista>

      <TablaLista
        columnas={['Custodio', 'Unidad', 'Equipos a su cargo', 'Estado']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay custodios con estos filtros.'}
      >
        {data?.data.map((c) => (
          <FilaLista key={c.id} abierta={detalle?.clase === 'custodio' && detalle.id === c.id} alAbrir={() => abrir('custodio', c.id)}>
            <TableCell>
              <NombreFila
                {...CUSTODIO}
                detalle={c.cargo}
                enlace={(className) => (
                  <EnlaceDetalle clase="custodio" id={c.id} className={className}>
                    {c.nombre_completo}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell className="whitespace-normal">
              {c.unidad.nombre}
              {!c.unidad.activo && <span className="block text-xs text-muted-foreground">Unidad inactiva</span>}
            </TableCell>
            <TableCell className="tabular-nums">{c.equipos_count ?? 0}</TableCell>
            <TableCell>
              <EtiquetaActivo clase="custodio" activo={c.activo} />
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && (
        <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => filtrar({ page })} />
      )}

      <DialogoCustodio abierto={dialogo} alCerrar={() => setDialogo(null)} />
      <VentanaDetalle />
    </>
  )
}
