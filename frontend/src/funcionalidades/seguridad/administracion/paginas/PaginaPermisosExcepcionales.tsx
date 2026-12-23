import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { useDetalle } from '@/hooks/useDetalle'
import { useDiferido } from '@/hooks/useDiferido'
import { formatearFecha } from '@/lib/fechas'
import { DialogoOtorgarPermiso } from '../componentes/DialogoOtorgarPermiso'
import { EtiquetaPermiso } from '../componentes/EtiquetaPermiso'
import { PestanasSeguridad } from '../componentes/PestanasSeguridad'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { EXCEPCIONAL } from '../estilos'
import { usePermisosExcepcionales } from '../hooks'
import type { FiltrosPermisosExcepcionales } from '../tipos'

const ESTADOS = [
  { value: 'todos', label: 'Todos' },
  { value: 'vigente', label: 'Vigentes' },
  { value: 'programado', label: 'Programados' },
  { value: 'vencido', label: 'Vencidos' },
  { value: 'revocado', label: 'Revocados' },
]
const VACIO: FiltrosPermisosExcepcionales = { buscar: '', estado: 'todos', page: 1 }

/** Permisos temporales con motivo y fecha de fin (RF-31). */
export default function PaginaPermisosExcepcionales() {
  const [f, setF] = useState(VACIO)
  const [otorgando, setOtorgando] = useState(false)
  const { data, isPending, isError } = usePermisosExcepcionales({ ...f, buscar: useDiferido(f.buscar) })
  const { detalle, abrir } = useDetalle()
  const filtrar = (cambio: Partial<FiltrosPermisosExcepcionales>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const hayFiltros = f.buscar !== '' || f.estado !== 'todos'

  return (
    <>
      <EncabezadoPagina titulo="Usuarios y roles" descripcion="Permisos temporales para un usuario, además de sus roles: con motivo y hasta 30 días.">
        <Button onClick={() => setOtorgando(true)}>Otorgar permiso</Button>
      </EncabezadoPagina>
      <PestanasSeguridad />

      <FiltrosLista buscar={f.buscar} alBuscar={(buscar) => filtrar({ buscar })} marcador="Usuario o permiso" hayFiltros={hayFiltros} alLimpiar={() => setF(VACIO)}>
        <CampoSeleccion
          id="filtro-estado"
          etiqueta="Estado"
          items={ESTADOS}
          valor={f.estado}
          alCambiar={(e) => filtrar({ estado: e as FiltrosPermisosExcepcionales['estado'] })}
        />
      </FiltrosLista>

      <TablaLista
        columnas={['Permiso', 'Usuario', 'Dónde vale', 'Hasta', 'Estado']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && (hayFiltros ? 'No hay permisos con estos filtros.' : 'No se otorgó ningún permiso excepcional.')}
      >
        {data?.data.map((p) => (
          <FilaLista key={p.id} abierta={detalle?.clase === 'permiso' && detalle.id === p.id} alAbrir={() => abrir('permiso', p.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                {...EXCEPCIONAL}
                detalle={<span className="line-clamp-1">{p.motivo}</span>}
                enlace={(className) => (
                  <EnlaceDetalle clase="permiso" id={p.id} className={className}>
                    {p.permiso.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell className="whitespace-normal">{p.usuario.nombre}</TableCell>
            <TableCell className="whitespace-normal">{p.ambito_nombre}</TableCell>
            <TableCell>{formatearFecha(p.finaliza_en)}</TableCell>
            <TableCell>
              <EtiquetaPermiso estado={p.estado} />
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => setF((d) => ({ ...d, page }))} />}

      <DialogoOtorgarPermiso abierto={otorgando} alCerrar={() => setOtorgando(false)} />
      <VentanaDetalle />
    </>
  )
}
