import { useState } from 'react'
import { Boxes, Building2, DoorOpen, Layers, MapPin, Shapes, Tag, UserRound, type LucideIcon } from 'lucide-react'
import { Link } from 'react-router-dom'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { TableCell } from '@/componentes/ui/table'
import { useCategorias } from '@/funcionalidades/catalogo/hooks'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { ESTADOS, type EstadoDispositivo, type FiltrosDispositivos } from '@/funcionalidades/dispositivos/tipos'
import { SIN_LUGAR } from '@/funcionalidades/infraestructura/componentes/FiltrosLugar'
import { VEN_CUSTODIOS } from '@/funcionalidades/organizacion/permisos'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { useDetalleUrl } from '@/hooks/useDetalleUrl'
import { useDiferido } from '@/hooks/useDiferido'
import { Indicadores } from '../componentes/Indicadores'
import { MarcoReporte } from '../componentes/MarcoReporte'
import { VentanaGrupo } from '../componentes/VentanaGrupo'
import { COLOR_ESTADO, LISTA_ESTADOS, opcionesEstado } from '../estados'
import { useReporte } from '../hooks'
import type { Agrupacion, Estados, FiltrosInventario, Grupo, ReporteInventario } from '../tipos'

const GRUPOS: Record<Agrupacion, { texto: string; icono: LucideIcon; filtro: keyof FiltrosDispositivos }> = {
  categoria: { texto: 'Categoría', icono: Shapes, filtro: 'categoria_id' },
  tipo: { texto: 'Tipo', icono: Boxes, filtro: 'tipo_id' },
  marca: { texto: 'Marca', icono: Tag, filtro: 'marca_id' },
  sede: { texto: 'Sede', icono: MapPin, filtro: 'sede_id' },
  edificio: { texto: 'Edificio', icono: Building2, filtro: 'edificio_id' },
  piso: { texto: 'Piso', icono: Layers, filtro: 'piso_id' },
  ambiente: { texto: 'Ambiente', icono: DoorOpen, filtro: 'ambiente_id' },
  custodio: { texto: 'Custodio', icono: UserRound, filtro: 'custodio_id' },
}
const VACIO: FiltrosInventario = { buscar: '', agrupar: 'categoria', categoria_id: null, estado: null, ...SIN_LUGAR }

/** Filtro que deja solo los equipos del grupo. */
const delGrupo = (agrupar: Agrupacion, g: Grupo): Partial<FiltrosDispositivos> =>
  g.id ? { [GRUPOS[agrupar].filtro]: g.id } : agrupar === 'custodio' ? { sin_custodio: true } : { por_ubicar: true }

/** Cuántos equipos hay por lugar, categoría, tipo, marca o custodio (RF-28). */
export default function PaginaInventario() {
  const tienePermiso = useTienePermiso()
  const [f, setF] = useState(VACIO)
  const filtros = { ...f, buscar: useDiferido(f.buscar) }
  const { data, isPending, isError } = useReporte<ReporteInventario>('inventario', filtros)
  const categorias = useCategorias()
  const { abierto, abrir, cerrar, enlace } = useDetalleUrl('grupo')
  const filtrar = (cambio: Partial<FiltrosInventario>) => setF((d) => ({ ...d, ...cambio }))
  const grupo = GRUPOS[f.agrupar]
  const elegido = data?.data.find((g) => String(g.id ?? 0) === abierto)
  const aspecto = (g: Grupo) => ({ icono: g.icono ? iconoDeTipo(g.icono) : grupo.icono, tono: tonoDeTipo(g.icono ?? 'router') })

  return (
    <MarcoReporte
      reporte="inventario"
      descripcion="Equipos por lugar, categoría, tipo, marca o custodio."
      filtros={f}
      alFiltrar={filtrar}
      alLimpiar={JSON.stringify(f) !== JSON.stringify({ ...VACIO, agrupar: f.agrupar }) && (() => setF({ ...VACIO, agrupar: f.agrupar }))}
      marcador={tienePermiso(VEN_CUSTODIOS) ? 'Nombre, código, serie, marca o custodio' : 'Nombre, código, serie o marca'}
      columnas="sm:grid-cols-2 lg:grid-cols-[1fr_12rem_14rem_12rem]"
      extra={
        <>
          <CampoSeleccion
            id="agrupar"
            etiqueta="Agrupar por"
            items={Object.entries(GRUPOS)
              .filter(([id]) => id !== 'custodio' || tienePermiso(VEN_CUSTODIOS))
              .map(([value, g]) => ({ value, label: g.texto }))}
            valor={f.agrupar}
            alCambiar={(v) => filtrar({ agrupar: v as Agrupacion })}
          />
          <CampoSeleccion
            id="categoria"
            etiqueta="Categoría"
            items={[{ value: '0', label: 'Todas' }, ...(categorias.data ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))]}
            valor={String(f.categoria_id ?? 0)}
            alCambiar={(v) => filtrar({ categoria_id: Number(v) || null })}
          />
          <CampoSeleccion
            id="estado"
            etiqueta="Estado"
            items={opcionesEstado}
            valor={f.estado ?? '0'}
            alCambiar={(v) => filtrar({ estado: v === '0' ? null : (v as EstadoDispositivo) })}
          />
        </>
      }
    >
      <Indicadores
        indicadores={[
          { id: 'total', texto: 'Equipos', valor: data?.resumen.total, color: 'azul' },
          ...LISTA_ESTADOS.map((e) => ({ id: e, texto: ESTADOS[e], valor: data && (data.resumen.estados[e] ?? 0), color: COLOR_ESTADO[e].punto })),
        ]}
      />
      <TablaLista
        columnas={[grupo.texto, 'Equipos', 'Por estado']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay equipos con estos filtros.'}
      >
        {data?.data.map((g) => (
          <FilaLista key={g.id ?? 0} abierta={g === elegido} alAbrir={() => abrir(g.id ?? 0)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                {...aspecto(g)}
                detalle={g.detalle}
                enlace={(className) => (
                  <Link to={enlace(g.id ?? 0)} className={className}>
                    {g.nombre}
                  </Link>
                )}
              />
            </TableCell>
            <TableCell className="font-medium tabular-nums">{g.total.toLocaleString('es-BO')}</TableCell>
            <TableCell className="w-1/2">
              <BarraEstados estados={g.estados} total={g.total} />
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {elegido && (
        <VentanaGrupo
          key={abierto}
          grupo={elegido}
          nombreGrupo={grupo.texto}
          {...aspecto(elegido)}
          filtros={{ ...filtros, ...delGrupo(f.agrupar, elegido) }}
          alCerrar={cerrar}
        />
      )}
    </MarcoReporte>
  )
}

/** Parte de los equipos en cada estado, con su cantidad debajo. */
function BarraEstados({ estados, total }: { estados: Estados; total: number }) {
  const presentes = LISTA_ESTADOS.filter((e) => estados[e])
  return (
    <div>
      <span className="flex h-1.5 gap-0.5" aria-hidden>
        {presentes.map((e) => (
          <span key={e} className={`min-w-1 rounded-full ${COLOR_ESTADO[e].barra}`} style={{ width: `${(estados[e]! / total) * 100}%` }} />
        ))}
      </span>
      <span className="mt-1.5 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
        {presentes.map((e) => (
          <span key={e} className="flex items-center gap-1 whitespace-nowrap">
            <span className={`size-1.5 rounded-full ${COLOR_ESTADO[e].barra}`} aria-hidden />
            {estados[e]} {ESTADOS[e].toLowerCase()}
          </span>
        ))}
      </span>
    </div>
  )
}
