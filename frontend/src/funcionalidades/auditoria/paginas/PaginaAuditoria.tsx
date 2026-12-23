import { useState } from 'react'
import { KeyRound, PencilLine } from 'lucide-react'
import { Link } from 'react-router-dom'
import { BotonExportar } from '@/componentes/comunes/BotonExportar'
import { CampoPeriodo } from '@/componentes/comunes/CampoPeriodo'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { Paginacion } from '@/componentes/comunes/Paginacion'
import { PestanasPagina } from '@/componentes/comunes/PestanasPagina'
import { Pildora } from '@/componentes/comunes/Pildora'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { TableCell } from '@/componentes/ui/table'
import { useDetalleUrl } from '@/hooks/useDetalleUrl'
import { useDiferido } from '@/hooks/useDiferido'
import { formatearFecha } from '@/lib/fechas'
import { VentanaRegistro } from '../componentes/VentanaRegistro'
import { aspecto, tonoAccion } from '../estilos'
import { useAuditoria, useOpcionesAuditoria } from '../hooks'
import type { FiltrosAuditoria, Grupo, Modulo } from '../tipos'

const VACIO: FiltrosAuditoria = { buscar: '', usuario_id: null, evento: null, modulo: null, desde: null, hasta: null, page: 1 }
const PESTANAS = [
  { ruta: '/auditoria', texto: 'Cambios', icono: PencilLine },
  { ruta: '/auditoria/accesos', texto: 'Accesos y exportaciones', icono: KeyRound },
]
const DESCRIPCION: Record<Grupo, string> = {
  cambios: 'Quién hizo cada cambio, cuándo y qué había antes.',
  accesos: 'Quién entró al sistema, los ingresos fallidos y lo que se exportó.',
}
const TODOS = '0'
const conTodos = (texto: string, lista?: { id: string | number; nombre: string }[]) => [
  { value: TODOS, label: texto },
  ...(lista ?? []).map((x) => ({ value: String(x.id), label: x.nombre })),
]
const elegido = (v: string) => (v === TODOS ? null : v)

/** Quién hizo qué y cuándo, con el valor anterior y el nuevo (RF-41). Los registros no se modifican. */
export default function PaginaAuditoria({ grupo }: { grupo: Grupo }) {
  const [f, setF] = useState(VACIO)
  const { data, isPending, isError } = useAuditoria({ ...f, grupo, buscar: useDiferido(f.buscar) })
  const opciones = useOpcionesAuditoria(grupo)
  const { abierto, abrir, cerrar, enlace } = useDetalleUrl()
  const filtrar = (cambio: Partial<FiltrosAuditoria>) => setF((d) => ({ ...d, page: 1, ...cambio }))
  const hayFiltros = JSON.stringify({ ...f, page: 1 }) !== JSON.stringify(VACIO)

  return (
    <>
      <EncabezadoPagina titulo="Auditoría" descripcion={DESCRIPCION[grupo]}>
        <BotonExportar url="/auditoria/exportar" filtros={{ ...f, grupo, page: null }} />
      </EncabezadoPagina>
      {opciones.data?.ve_accesos !== false && <PestanasPagina nombre="Auditoría" pestanas={PESTANAS} />}

      <div className="mb-3 grid gap-2">
        <Label htmlFor="buscar">Buscar</Label>
        <Input id="buscar" placeholder={grupo === 'cambios' ? 'Nombre o código de un equipo, lugar, red o usuario' : 'Usuario o reporte'} value={f.buscar} onChange={(e) => filtrar({ buscar: e.target.value })} />
      </div>
      <div className={`mb-3 grid items-start gap-3 sm:grid-cols-2 ${grupo === 'cambios' ? 'lg:grid-cols-[1fr_1fr_1fr_21rem]' : 'lg:grid-cols-[1fr_1fr_21rem]'}`}>
        <CampoSeleccion
          id="usuario"
          etiqueta="Usuario"
          items={conTodos('Todos', opciones.data?.usuarios)}
          valor={String(f.usuario_id ?? TODOS)}
          alCambiar={(v) => filtrar({ usuario_id: Number(v) || null })}
        />
        <CampoSeleccion
          id="accion"
          etiqueta="Acción"
          items={conTodos('Todas', opciones.data?.acciones)}
          valor={f.evento ?? TODOS}
          alCambiar={(v) => filtrar({ evento: elegido(v) })}
        />
        {grupo === 'cambios' && (
          <CampoSeleccion
            id="modulo"
            etiqueta="Módulo"
            items={conTodos('Todos', opciones.data?.modulos)}
            valor={f.modulo ?? TODOS}
            alCambiar={(v) => filtrar({ modulo: elegido(v) as Modulo | null })}
          />
        )}
        <CampoPeriodo valor={f} alCambiar={({ desde, hasta }) => filtrar({ desde, hasta })} />
      </div>
      {hayFiltros && (
        <div className="mb-3 flex justify-end">
          <Button variant="outline" size="sm" onClick={() => setF(VACIO)}>
            Limpiar filtros
          </Button>
        </div>
      )}

      <TablaLista
        columnas={['Elemento', 'Acción', grupo === 'cambios' ? 'Cambio' : 'Detalle', 'Usuario', 'Fecha']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay registros con estos filtros.'}
      >
        {data?.data.map((r) => (
          <FilaLista key={r.id} abierta={String(r.id) === abierto} alAbrir={() => abrir(r.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                {...aspecto(r)}
                detalle={r.tipo}
                enlace={(className) => (
                  <Link to={enlace(r.id)} className={className}>
                    {r.elemento}
                  </Link>
                )}
              />
            </TableCell>
            <TableCell>
              <Pildora tono={tonoAccion(r.evento)}>{r.accion}</Pildora>
            </TableCell>
            <TableCell className="whitespace-normal text-muted-foreground">{r.resumen ?? '—'}</TableCell>
            <TableCell>{r.usuario ?? 'Sistema'}</TableCell>
            <TableCell>{formatearFecha(r.ocurrido_en)}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => setF((d) => ({ ...d, page }))} />}

      {Number(abierto) > 0 && <VentanaRegistro key={abierto} id={Number(abierto)} alCerrar={cerrar} />}
    </>
  )
}
