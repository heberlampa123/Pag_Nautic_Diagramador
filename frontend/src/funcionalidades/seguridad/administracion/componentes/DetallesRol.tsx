import { useState } from 'react'
import { isAxiosError } from 'axios'
import { Check, LayoutGrid, ListChecks, Minus, Pencil } from 'lucide-react'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { CabeceraFicha, TarjetaCambio, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { contar } from '@/lib/textos'
import { porModulo, ROL, ROL_ADMINISTRADOR, USUARIO } from '../estilos'
import { useEliminarRol, usePermisos, useRol, useUsuarios } from '../hooks'
import type { Rol } from '../tipos'
import { DialogoRol } from './DialogoRol'
import { EstadoUsuario } from './EstadoUsuario'

type Pestana = 'resumen' | 'permisos' | 'usuarios'

export function DetallesRol({ id, alCerrar }: { id: number; alCerrar: () => void }) {
  const { data: r, error } = useRol(id)
  const { data: catalogo } = usePermisos()
  const eliminar = useEliminarRol()
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [editando, setEditando] = useState(false)
  const otorgados = r?.permisos?.length ?? 0

  const pestanas: PestanaFicha<Pestana>[] = r
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'permisos', texto: 'Permisos', icono: ListChecks, cuenta: `${otorgados}/${catalogo?.length ?? '…'}` },
        { id: 'usuarios', texto: 'Usuarios', icono: USUARIO.icono, cuenta: String(r.usuarios_count ?? 0) },
      ]
    : []

  return (
    <VentanaFicha
      titulo={`Detalles del rol ${r?.nombre ?? ''}`}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...ROL}
          titulo={r?.nombre ?? 'Rol'}
          subtitulo={r && (r.es_sistema ? 'Rol predefinido' : 'Rol propio')}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            r &&
            pestana !== 'usuarios' && (
              <>
                <Button size="sm" variant="outline" onClick={() => setEditando(true)}>
                  <Pencil /> Editar
                </Button>
                {!r.es_sistema && (
                  <BotonEliminar id={r.id} nombre={r.nombre} descripcion="Solo puede eliminarse si no está asignado a ningún usuario." eliminar={eliminar} alEliminar={alCerrar} />
                )}
              </>
            )
          }
        />
      }
      encima={r && <DialogoRol rol={r} abierto={editando} alCerrar={() => setEditando(false)} />}
    >
      {!r ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este rol no existe.' : 'No se pudo cargar el rol.'}
        </p>
      ) : pestana === 'permisos' ? (
        <Permisos rol={r} />
      ) : pestana === 'usuarios' ? (
        <Usuarios rolId={r.id} />
      ) : (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
          <TarjetaCambio
            icono={ListChecks}
            etiqueta="Permisos"
            valor={contar(otorgados, 'permiso', 'permisos')}
            detalle={r.nombre === ROL_ADMINISTRADOR ? 'Conserva siempre todos.' : undefined}
            accion={{ texto: 'Ver', nombre: 'Ver sus permisos', alPresionar: () => setPestana('permisos') }}
          />
          <TarjetaCambio
            icono={USUARIO.icono}
            etiqueta="Usuarios"
            valor={contar(r.usuarios_count ?? 0, 'usuario', 'usuarios')}
            detalle="El rol se asigna en los detalles de cada usuario."
            accion={{ texto: 'Ver', nombre: 'Ver quiénes lo tienen', alPresionar: () => setPestana('usuarios') }}
          />
          <section className="col-span-full rounded-xl border bg-card p-3 shadow-xs">
            <h3 className="mb-1.5 text-sm font-semibold">Descripción</h3>
            <p className="text-sm whitespace-pre-line text-muted-foreground">{r.descripcion || 'Sin descripción.'}</p>
          </section>
        </div>
      )}
    </VentanaFicha>
  )
}

/** Todo el catálogo, por módulo: lo que permite y lo que no. */
function Permisos({ rol }: { rol: Rol }) {
  const { data } = usePermisos()
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      {porModulo(data).map(([modulo, lista]) => (
        <section key={modulo} className="rounded-xl border bg-card p-3 shadow-xs">
          <h3 className="mb-1.5 text-sm font-semibold">{modulo}</h3>
          <ul className="grid gap-1.5 text-sm">
            {lista.map((p) => {
              const tiene = rol.permisos?.includes(p.codigo)
              const Icono = tiene ? Check : Minus
              return (
                <li key={p.codigo} className={`flex items-start gap-2 ${tiene ? '' : 'text-muted-foreground'}`}>
                  <Icono className={`mt-0.5 size-4 shrink-0 ${tiene ? 'text-emerald-600 dark:text-emerald-400' : 'opacity-50'}`} aria-label={tiene ? 'Permitido:' : 'No permitido:'} />
                  {p.nombre}
                </li>
              )
            })}
          </ul>
        </section>
      ))}
    </div>
  )
}

function Usuarios({ rolId }: { rolId: number }) {
  const { data, isPending, isError } = useUsuarios({ buscar: '', estado: 'todos', rol_id: rolId, page: 1, por_pagina: 100 })
  return (
    <ListaFicha cargando={isPending} error={isError} vacio="Ningún usuario tiene este rol." mostrados={data?.data.length ?? 0} total={data?.meta.total}>
      {data?.data.map((u) => (
        <FilaFicha
          key={u.id}
          {...USUARIO}
          nombre={u.nombre}
          detalle={u.asignaciones
            .filter((a) => a.rol_id === rolId)
            .map((a) => a.ambito_nombre)
            .join(', ')}
          estado={<EstadoUsuario usuario={u} />}
          enlace={(className, contenido) => (
            <EnlaceDetalle clase="usuario" id={u.id} className={className}>
              {contenido}
            </EnlaceDetalle>
          )}
        />
      ))}
    </ListaFicha>
  )
}
