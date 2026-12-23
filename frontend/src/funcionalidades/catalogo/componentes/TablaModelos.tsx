import type { ReactNode } from 'react'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { Pildora } from '@/componentes/comunes/Pildora'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { TableCell } from '@/componentes/ui/table'
import { marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import { useDetalle } from '@/hooks/useDetalle'
import { useModelos } from '../hooks'
import { iconoDeTipo, tonoDeTipo } from '../iconos'
import type { FiltrosModelos, ModeloDispositivo } from '../tipos'

interface Props {
  filtros: FiltrosModelos
  alPaginar: (page: number) => void
  vacio: string
  /** Última columna: lo que importa en cada pantalla. */
  ultima: { titulo: string; celda: (m: ModeloDispositivo) => ReactNode }
}

export function TablaModelos({ filtros, alPaginar, vacio, ultima }: Props) {
  const { data, isPending, isError } = useModelos(filtros)
  const { detalle, abrir } = useDetalle()
  return (
    <>
      <TablaLista
        columnas={['Modelo', 'Tipo', 'Puertos', 'Equipos', ultima.titulo]}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && vacio}
      >
        {data?.data.map((m) => (
          <FilaLista key={m.id} abierta={detalle?.clase === 'modelo' && detalle.id === m.id} alAbrir={() => abrir('modelo', m.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                icono={iconoDeTipo(m.tipo.icono)}
                tono={tonoDeTipo(m.tipo.icono)}
                enlace={(className) => (
                  <EnlaceDetalle clase="modelo" id={m.id} className={className}>
                    {marcaYModelo(m.marca.nombre, m.nombre)}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell>{m.tipo.nombre}</TableCell>
            <TableCell className="tabular-nums">{m.puertos_count ?? 0}</TableCell>
            <TableCell className="tabular-nums">{m.dispositivos_count ?? 0}</TableCell>
            <TableCell>{ultima.celda(m)}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={alPaginar} />}
    </>
  )
}

export const EtiquetaRevision = ({ modelo }: { modelo: ModeloDispositivo }) =>
  modelo.estado_revision === 'por_revisar' ? <Pildora tono="ambar">Por revisar</Pildora> : <Pildora tono="verde">Aprobado</Pildora>
