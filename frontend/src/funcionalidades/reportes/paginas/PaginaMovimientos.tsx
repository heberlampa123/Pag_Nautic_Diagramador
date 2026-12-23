import { useState } from 'react'
import { CampoPeriodo, ultimosDias, type Periodo } from '@/componentes/comunes/CampoPeriodo'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { Pildora } from '@/componentes/comunes/Pildora'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { TableCell } from '@/componentes/ui/table'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { EVENTOS } from '@/funcionalidades/dispositivos/eventos'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import type { TipoEvento } from '@/funcionalidades/dispositivos/tipos'
import { SIN_LUGAR } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import { useDiferido } from '@/hooks/useDiferido'
import { formatearFecha } from '@/lib/fechas'
import { MarcoReporte } from '../componentes/MarcoReporte'
import { useReporte } from '../hooks'
import type { FiltrosReporte, ReporteMovimientos } from '../tipos'

interface Filtros extends FiltrosReporte, Periodo {
  tipo_evento: TipoEvento | null
}

/** Altas, traslados, cambios y cableado de un periodo (RF-41). Empieza con los últimos 30 días. */
export default function PaginaMovimientos() {
  const [vacio] = useState<Filtros>(() => ({ buscar: '', tipo_evento: null, ...ultimosDias(30), ...SIN_LUGAR, page: 1 }))
  const [f, setF] = useState(vacio)
  const { data, isPending, isError } = useReporte<ReporteMovimientos>('movimientos', { ...f, buscar: useDiferido(f.buscar) })
  const { fichaId, abrir } = useFicha()
  const filtrar = (cambio: Partial<Filtros>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const cuentas = data?.resumen.tipos ?? {}

  return (
    <MarcoReporte
      reporte="movimientos"
      descripcion="Altas, traslados, cambios de estado y custodio, mantenimientos y cableado."
      filtros={f}
      alFiltrar={filtrar}
      alLimpiar={JSON.stringify({ ...f, page: 1 }) !== JSON.stringify(vacio) && (() => setF(vacio))}
      marcador="Nombre, código, serie o marca del equipo"
      columnas="lg:grid-cols-[1fr_14rem_21rem]"
      extra={
        <>
          <CampoSeleccion
            id="movimiento"
            etiqueta="Movimiento"
            items={[
              { value: '0', label: `Todos (${data?.resumen.total ?? 0})` },
              ...Object.entries(EVENTOS)
                .filter(([id]) => cuentas[id as TipoEvento] || id === f.tipo_evento)
                .map(([value, e]) => ({ value, label: `${e.texto} (${cuentas[value as TipoEvento] ?? 0})` })),
            ]}
            valor={f.tipo_evento ?? '0'}
            alCambiar={(v) => filtrar({ tipo_evento: v === '0' ? null : (v as TipoEvento) })}
          />
          <CampoPeriodo valor={f} alCambiar={({ desde, hasta }) => filtrar({ desde, hasta })} />
        </>
      }
    >
      <TablaLista
        columnas={['Equipo', 'Movimiento', 'Detalle', 'Realizado por', 'Fecha']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay movimientos con estos filtros.'}
      >
        {data?.data.map((m) => (
          <FilaLista key={m.id} abierta={m.dispositivo.id === fichaId} alAbrir={() => abrir(m.dispositivo.id, 'historial')}>
            <TableCell>
              <NombreFila
                icono={iconoDeTipo(m.dispositivo.icono)}
                tono={tonoDeTipo(m.dispositivo.icono)}
                enlace={(className) => (
                  <EnlaceFicha id={m.dispositivo.id} pestana="historial" className={className}>
                    {m.dispositivo.nombre}
                  </EnlaceFicha>
                )}
              />
            </TableCell>
            <TableCell>
              <Pildora tono={EVENTOS[m.tipo_evento]?.tono ?? 'gris'}>{m.tipo}</Pildora>
            </TableCell>
            <TableCell className="whitespace-normal">
              {m.descripcion}
              {m.motivo && <span className="block text-xs text-muted-foreground">Motivo: {m.motivo}</span>}
            </TableCell>
            <TableCell>{m.realizado_por ?? 'Sistema'}</TableCell>
            <TableCell>{formatearFecha(m.ocurrido_en)}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => setF((d) => ({ ...d, page }))} />}
    </MarcoReporte>
  )
}
