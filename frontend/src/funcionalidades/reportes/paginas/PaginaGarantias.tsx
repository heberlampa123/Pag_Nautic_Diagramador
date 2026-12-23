import { formatearDia } from '@/lib/fechas'
import { CeldaUbicacion } from '@/funcionalidades/dispositivos/componentes/CeldaUbicacion'
import { useState } from 'react'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { Pildora } from '@/componentes/comunes/Pildora'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { TableCell } from '@/componentes/ui/table'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { lineasLugar, marcaYModelo } from '@/funcionalidades/dispositivos/textos'
import { SIN_LUGAR } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import { useDiferido } from '@/hooks/useDiferido'
import { Indicadores } from '../componentes/Indicadores'
import { MarcoReporte } from '../componentes/MarcoReporte'
import { useReporte } from '../hooks'
import type { FiltrosReporte, Plazo, ReporteGarantias } from '../tipos'

const VACIO: FiltrosReporte & { plazo: Plazo | null } = { buscar: '', plazo: null, ...SIN_LUGAR, page: 1 }

function faltan(dias: number) {
  if (dias < 0) return dias === -1 ? 'Venció ayer' : `Venció hace ${-dias} días`
  return dias === 0 ? 'Vence hoy' : dias === 1 ? 'Vence mañana' : `En ${dias} días`
}

/** Garantías vencidas y por vencer (RF-44). */
export default function PaginaGarantias() {
  const [f, setF] = useState(VACIO)
  const { data, isPending, isError } = useReporte<ReporteGarantias>('garantias', { ...f, buscar: useDiferido(f.buscar) })
  const { fichaId, abrir } = useFicha()
  const filtrar = (cambio: Partial<typeof f>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const r = data?.resumen

  return (
    <MarcoReporte
      reporte="garantias"
      descripcion="Garantías vencidas y por vencer. Elija un grupo para ver sus equipos."
      filtros={f}
      alFiltrar={filtrar}
      alLimpiar={JSON.stringify({ ...f, page: 1, plazo: VACIO.plazo }) !== JSON.stringify(VACIO) && (() => setF({ ...VACIO, plazo: f.plazo }))}
      marcador="Nombre, código, serie o marca"
    >
      <Indicadores
        elegido={f.plazo ?? data?.plazo}
        alElegir={(plazo) => filtrar({ plazo: plazo as Plazo })}
        indicadores={[
          { id: 'vencidas', texto: 'Vencidas', valor: r?.vencidas, color: 'rojo' },
          { id: 'en_30', texto: 'Vencen en 30 días', valor: r?.en_30, color: 'ambar' },
          { id: 'en_60', texto: 'Vencen en 60 días', valor: r?.en_60, color: 'ambar' },
          { id: 'en_90', texto: 'Vencen en 90 días', valor: r?.en_90, color: 'ambar' },
          { id: 'sin_dato', texto: 'Sin fecha', valor: r?.sin_dato, color: 'gris' },
        ]}
      />
      <TablaLista
        columnas={['Equipo', 'Marca y modelo', 'Proveedor', 'Ubicación', 'Garantía']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'Ningún equipo en este grupo.'}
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
            <TableCell>{marcaYModelo(d.marca, d.modelo)}</TableCell>
            <TableCell className="whitespace-normal">{d.proveedor ?? '—'}</TableCell>
            <CeldaUbicacion lineas={d.lugar ? lineasLugar(d.lugar) : null} />
            <TableCell>
              {d.garantia_hasta === null || d.dias === null ? (
                <Pildora tono="gris">Sin fecha</Pildora>
              ) : (
                <>
                  <Pildora tono={d.dias < 0 ? 'rojo' : 'ambar'}>{faltan(d.dias)}</Pildora>
                  <span className="mt-0.5 block text-xs text-muted-foreground">{formatearDia(d.garantia_hasta)}</span>
                </>
              )}
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => setF((d) => ({ ...d, page }))} />}
    </MarcoReporte>
  )
}
