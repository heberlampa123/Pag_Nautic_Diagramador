import { lineasLugar } from '@/funcionalidades/dispositivos/textos'
import { CeldaUbicacion } from '@/funcionalidades/dispositivos/componentes/CeldaUbicacion'
import { useState } from 'react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { TableCell } from '@/componentes/ui/table'
import { useTipos } from '@/funcionalidades/catalogo/hooks'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { SIN_LUGAR } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import { useDiferido } from '@/hooks/useDiferido'
import { BarraUso } from '../componentes/BarraUso'
import { Indicadores } from '../componentes/Indicadores'
import { MarcoReporte } from '../componentes/MarcoReporte'
import { useReporte } from '../hooks'
import type { FiltrosReporte, ReportePuertos } from '../tipos'

/** Los que reparten la red (ReportePuertos del backend). */
const CON_PUERTOS = ['switch', 'patch_panel', 'odf', 'router']
const VACIO = { buscar: '', tipo_id: null as number | null, ...SIN_LUGAR, page: 1 }

/** Puertos ocupados, libres e inhabilitados de switches, patch panels y routers (RF-29). */
export default function PaginaPuertos() {
  const [f, setF] = useState<FiltrosReporte & { tipo_id: number | null }>(VACIO)
  const { data, isPending, isError } = useReporte<ReportePuertos>('puertos', { ...f, buscar: useDiferido(f.buscar) })
  const tipos = useTipos(null)
  const { fichaId, abrir } = useFicha()
  const filtrar = (cambio: Partial<typeof f>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const r = data?.resumen

  return (
    <MarcoReporte
      reporte="puertos"
      descripcion="Puertos ocupados y libres de switches, patch panels y routers."
      filtros={f}
      alFiltrar={filtrar}
      alLimpiar={JSON.stringify({ ...f, page: 1 }) !== JSON.stringify(VACIO) && (() => setF(VACIO))}
      marcador="Nombre, código, serie o marca"
      columnas="sm:grid-cols-[1fr_14rem]"
      extra={
        <CampoSeleccion
          id="tipo"
          etiqueta="Tipo"
          items={[
            { value: '0', label: 'Todos' },
            ...(tipos.data ?? []).filter((t) => CON_PUERTOS.includes(t.icono)).map((t) => ({ value: String(t.id), label: t.nombre })),
          ]}
          valor={String(f.tipo_id ?? 0)}
          alCambiar={(v) => filtrar({ tipo_id: Number(v) || null })}
        />
      }
    >
      <Indicadores
        indicadores={[
          { id: 'total', texto: 'Puertos', valor: r?.total, color: 'azul' },
          { id: 'ocupados', texto: 'Ocupados', valor: r?.ocupados, color: 'verde' },
          { id: 'libres', texto: 'Libres', valor: r?.libres, color: 'gris' },
          { id: 'inhabilitados', texto: 'Inhabilitados', valor: r?.inhabilitados, color: 'rojo' },
        ]}
      />
      <TablaLista
        columnas={['Equipo', 'Ubicación', 'Ocupación', 'Libres', 'Inhabilitados']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay equipos con puertos con estos filtros.'}
      >
        {data?.data.map((d) => (
          <FilaLista key={d.id} abierta={d.id === fichaId} alAbrir={() => abrir(d.id)}>
            <TableCell>
              <NombreFila
                icono={iconoDeTipo(d.tipo.icono)}
                tono={tonoDeTipo(d.tipo.icono)}
                detalle={d.tipo.nombre}
                enlace={(className) => (
                  <EnlaceFicha id={d.id} className={className}>
                    {d.nombre}
                  </EnlaceFicha>
                )}
              />
            </TableCell>
            <CeldaUbicacion lineas={d.lugar ? lineasLugar(d.lugar) : null} />
            <TableCell>
              <BarraUso usados={d.ocupados} total={d.total} />
            </TableCell>
            <TableCell className="tabular-nums">{d.libres}</TableCell>
            <TableCell className="tabular-nums">{d.inhabilitados}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => setF((d) => ({ ...d, page }))} />}
    </MarcoReporte>
  )
}
