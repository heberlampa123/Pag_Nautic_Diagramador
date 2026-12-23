import { useState } from 'react'
import { DoorOpen, LayoutGrid, Network, Pencil, Plus } from 'lucide-react'
import { Link } from 'react-router-dom'
import { CabeceraFicha, GrupoDatos, TarjetaCambio, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { CUSTODIO, UNIDAD } from '../estilos'
import { useAmbientesUnidad, useArbolUnidades, useCustodios } from '../hooks'
import type { UnidadEnArbol } from '../tipos'
import { DialogoCustodio, type ModoCustodio } from './DialogoCustodio'
import { DialogoUnidad, type ModoUnidad } from './DialogoUnidad'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { EstadoActivo, EtiquetaActivo } from './EstadoActivo'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'

type Pestana = 'resumen' | 'custodios' | 'ambientes'

const TONO_AMBIENTE = { icono: 'text-slate-700 dark:text-slate-200', fondo: 'bg-card' }

export function DetallesUnidad({ id, abierta, alCerrar }: { id: number; abierta: boolean; alCerrar: () => void }) {
  const { arbol, isError } = useArbolUnidades('todos')
  const u = arbol?.find((x) => x.id === id)
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [unidad, setUnidad] = useState<ModoUnidad | null>(null)
  const [custodio, setCustodio] = useState<ModoCustodio | null>(null)

  const pestanas: PestanaFicha<Pestana>[] = u
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'custodios', texto: 'Custodios', icono: CUSTODIO.icono, cuenta: String(u.custodios_count ?? 0) },
        { id: 'ambientes', texto: 'Ambientes', icono: DoorOpen, cuenta: String(u.ambientes_count ?? 0) },
      ]
    : []

  return (
    <VentanaFicha
      titulo={`Detalles de ${u?.nombre ?? 'la unidad'}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...UNIDAD}
          titulo={u?.nombre ?? 'Unidad'}
          subtitulo={u && ['Unidad organizacional', u.codigo].filter(Boolean).join(' · ')}
          estado={u && <EstadoActivo clase="unidad" id={u.id} nombre={u.nombre} activo={u.activo} />}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            u?.activo &&
            (pestana === 'resumen' ? (
              <Button size="sm" variant="outline" onClick={() => setUnidad({ modo: 'editar', unidad: u })}>
                <Pencil /> Editar
              </Button>
            ) : (
              pestana === 'custodios' && (
                <Button size="sm" variant="outline" onClick={() => setCustodio({ modo: 'registrar', unidadId: u.id })}>
                  <Plus /> Registrar custodio
                </Button>
              )
            ))
          }
        />
      }
      encima={
        <>
          <DialogoUnidad abierto={unidad} alCerrar={() => setUnidad(null)} />
          <DialogoCustodio abierto={custodio} alCerrar={() => setCustodio(null)} />
        </>
      }
    >
      {u && arbol ? (
        <>
          {pestana === 'resumen' && <Resumen u={u} arbol={arbol} alMover={() => setUnidad({ modo: 'dependencia', unidad: u })} />}
          {pestana === 'custodios' && <Custodios unidadId={u.id} />}
          {pestana === 'ambientes' && <Ambientes unidadId={u.id} />}
        </>
      ) : (
        <p className="text-muted-foreground">{isError ? 'No se pudo cargar la unidad.' : arbol ? 'Esta unidad no existe.' : 'Cargando…'}</p>
      )}
    </VentanaFicha>
  )
}

function Resumen({ u, arbol, alMover }: { u: UnidadEnArbol; arbol: UnidadEnArbol[]; alMover: () => void }) {
  const padre = arbol.find((x) => x.id === u.padre_id)
  const hijas = arbol.filter((x) => x.padre_id === u.id)
  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-3">
      <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
        <TarjetaCambio
          icono={Network}
          etiqueta="Depende de"
          valor={padre?.nombre ?? 'Ninguna'}
          detalle={padre ? (padre.profundidad > 0 ? padre.ruta : undefined) : 'Es una unidad principal'}
          accion={u.activo ? { texto: 'Cambiar', nombre: 'Cambiar de quién depende', alPresionar: alMover } : undefined}
        />
        <GrupoDatos
          titulo="Identificación"
          datos={[
            ['Nombre', u.nombre],
            ['Código', u.codigo],
          ]}
        />
      </div>
      <h3 className="mt-1 text-sm font-semibold">Unidades que dependen de ella</h3>
      <ListaFicha vacio="Ninguna unidad depende de ella." mostrados={hijas.length}>
        {hijas.map((h) => (
          <FilaFicha
            key={h.id}
            {...UNIDAD}
            nombre={h.nombre}
            detalle={h.codigo}
            estado={!h.activo && <EtiquetaActivo clase="unidad" activo={false} />}
            enlace={(className, contenido) => (
              <EnlaceDetalle clase="unidad" id={h.id} className={className}>
                {contenido}
              </EnlaceDetalle>
            )}
          />
        ))}
      </ListaFicha>
    </div>
  )
}

function Custodios({ unidadId }: { unidadId: number }) {
  const { data, isPending, isError } = useCustodios({ buscar: '', unidad_id: unidadId, estado: 'activos', page: 1, por_pagina: 100 })
  return (
    <ListaFicha
      cargando={isPending}
      error={isError}
      vacio="No tiene custodios activos."
      mostrados={data?.data.length ?? 0}
      total={data?.meta.total}
    >
      {data?.data.map((c) => (
        <FilaFicha
          key={c.id}
          {...CUSTODIO}
          nombre={c.nombre_completo}
          detalle={c.cargo}
          estado={<span className="text-xs text-muted-foreground">{c.equipos_count === 1 ? '1 equipo' : `${c.equipos_count ?? 0} equipos`}</span>}
          enlace={(className, contenido) => (
            <EnlaceDetalle clase="custodio" id={c.id} className={className}>
              {contenido}
            </EnlaceDetalle>
          )}
        />
      ))}
    </ListaFicha>
  )
}

function Ambientes({ unidadId }: { unidadId: number }) {
  const { data, isPending, isError } = useAmbientesUnidad(unidadId)
  return (
    <ListaFicha
      cargando={isPending}
      error={isError}
      vacio="No es responsable de ningún ambiente. Se asigna al editar un ambiente en Sedes y ambientes."
      mostrados={data?.length ?? 0}
    >
      {data?.map((a) => (
        <FilaFicha
          key={a.id}
          icono={DoorOpen}
          tono={TONO_AMBIENTE}
          nombre={a.nombre}
          detalle={a.lugar}
          estado={<span className="text-xs text-muted-foreground">Ver en el plano</span>}
          enlace={(className, contenido) => (
            <Link to={`/infraestructura/piso/${a.piso_id}/plano?ambiente=${a.id}`} className={className}>
              {contenido}
            </Link>
          )}
        />
      ))}
    </ListaFicha>
  )
}
