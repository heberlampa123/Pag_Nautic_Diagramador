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
import { DialogoUsuario } from '../componentes/DialogoUsuario'
import { EstadoUsuario } from '../componentes/EstadoUsuario'
import { PestanasSeguridad } from '../componentes/PestanasSeguridad'
import { VentanaDetalle } from '../componentes/VentanaDetalle'
import { USUARIO } from '../estilos'
import { useRoles, useUsuarios } from '../hooks'
import type { FiltrosUsuarios } from '../tipos'

const ESTADOS = [
  { value: 'todos', label: 'Todos' },
  { value: 'activos', label: 'Activos' },
  { value: 'inactivos', label: 'Inactivos' },
]
const VACIO: FiltrosUsuarios = { buscar: '', estado: 'todos', rol_id: null, page: 1 }
const TODOS = '0'

/** Cuentas de acceso (RF-02, RF-03). */
export default function PaginaUsuarios() {
  const [f, setF] = useState(VACIO)
  const [registrando, setRegistrando] = useState(false)
  const { data, isPending, isError } = useUsuarios({ ...f, buscar: useDiferido(f.buscar) })
  const roles = useRoles()
  const { detalle, abrir } = useDetalle()
  const filtrar = (cambio: Partial<FiltrosUsuarios>) => setF((d) => ({ ...d, page: 1, ...cambio }))

  return (
    <>
      <EncabezadoPagina titulo="Usuarios y roles" descripcion="Cuentas de acceso y lo que puede hacer cada una.">
        <Button onClick={() => setRegistrando(true)}>Registrar usuario</Button>
      </EncabezadoPagina>
      <PestanasSeguridad />

      <FiltrosLista
        buscar={f.buscar}
        alBuscar={(buscar) => filtrar({ buscar })}
        marcador="Nombre, usuario o correo"
        hayFiltros={f.buscar !== '' || f.estado !== 'todos' || f.rol_id !== null}
        alLimpiar={() => setF(VACIO)}
      >
        <CampoSeleccion
          id="filtro-rol"
          etiqueta="Rol"
          items={[{ value: TODOS, label: 'Todos' }, ...(roles.data ?? []).map((r) => ({ value: String(r.id), label: r.nombre }))]}
          valor={String(f.rol_id ?? TODOS)}
          alCambiar={(v) => filtrar({ rol_id: Number(v) || null })}
        />
        <CampoSeleccion
          id="filtro-estado"
          etiqueta="Estado"
          items={ESTADOS}
          valor={f.estado}
          alCambiar={(e) => filtrar({ estado: e as FiltrosUsuarios['estado'] })}
        />
      </FiltrosLista>

      <TablaLista
        columnas={['Usuario', 'Roles', 'Último acceso', 'Estado']}
        cargando={isPending}
        error={isError}
        vacio={data?.data.length === 0 && 'No hay usuarios con estos filtros.'}
      >
        {data?.data.map((u) => (
          <FilaLista key={u.id} abierta={detalle?.clase === 'usuario' && detalle.id === u.id} alAbrir={() => abrir('usuario', u.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                {...USUARIO}
                detalle={u.usuario}
                enlace={(className) => (
                  <EnlaceDetalle clase="usuario" id={u.id} className={className}>
                    {u.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell className="whitespace-normal">
              {[...new Set(u.asignaciones.map((a) => a.rol))].join(', ') || <span className="text-muted-foreground">Sin roles</span>}
            </TableCell>
            <TableCell>{u.ultimo_acceso ? formatearFecha(u.ultimo_acceso) : <span className="text-muted-foreground">Nunca</span>}</TableCell>
            <TableCell>
              <EstadoUsuario usuario={u} />
            </TableCell>
          </FilaLista>
        ))}
      </TablaLista>
      {data && <Paginacion pagina={data.meta.current_page} ultima={data.meta.last_page} total={data.meta.total} alCambiar={(page) => setF((d) => ({ ...d, page }))} />}

      <DialogoUsuario abierto={registrando} alCerrar={() => setRegistrando(false)} />
      <VentanaDetalle />
    </>
  )
}
