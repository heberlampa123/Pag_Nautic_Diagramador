import { useState } from 'react'
import { isAxiosError } from 'axios'
import { KeyRound, LayoutGrid, Pencil, Plus, Trash2 } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { CabeceraFicha, GrupoDatos, TarjetaCambio, type PestanaFicha } from '@/componentes/comunes/Ficha'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { formatearFecha } from '@/lib/fechas'
import { mensajeError } from '../../errores'
import { useSesion } from '../../hooks/useSesion'
import { EXCEPCIONAL, ROL, USUARIO } from '../estilos'
import { useAccionesUsuario, usePermisosExcepcionales, useUsuario } from '../hooks'
import type { UsuarioAdmin } from '../tipos'
import { DialogoAsignarRol } from './DialogoAsignarRol'
import { DialogoOtorgarPermiso } from './DialogoOtorgarPermiso'
import { DialogoRestablecer } from './DialogoRestablecer'
import { DialogoUsuario } from './DialogoUsuario'
import { CambiarEstadoUsuario } from './EstadoUsuario'
import { EtiquetaPermiso } from './EtiquetaPermiso'

type Pestana = 'resumen' | 'roles' | 'excepcionales'
type Dialogo = 'editar' | 'restablecer' | 'asignar' | 'otorgar'

export function DetallesUsuario({ id, alCerrar }: { id: number; alCerrar: () => void }) {
  const { data: u, error } = useUsuario(id)
  const { usuario: yo } = useSesion()
  const navegar = useNavigate()
  const [pestana, setPestana] = useState<Pestana>('resumen')
  const [dialogo, setDialogo] = useState<Dialogo | null>(null)
  const cerrarDialogo = () => setDialogo(null)

  const pestanas: PestanaFicha<Pestana>[] = u
    ? [
        { id: 'resumen', texto: 'Resumen', icono: LayoutGrid },
        { id: 'roles', texto: 'Roles', icono: ROL.icono, cuenta: String(u.asignaciones.length) },
        { id: 'excepcionales', texto: 'Permisos excepcionales', icono: EXCEPCIONAL.icono },
      ]
    : []
  // Nadie se otorga permisos a sí mismo (RN-14).
  const acciones: Record<Pestana, { texto: string; icono: typeof Plus; dialogo: Dialogo } | null> = {
    resumen: { texto: 'Editar', icono: Pencil, dialogo: 'editar' },
    roles: { texto: 'Asignar rol', icono: Plus, dialogo: 'asignar' },
    excepcionales: u?.activo && u.id !== yo?.id ? { texto: 'Otorgar permiso', icono: Plus, dialogo: 'otorgar' } : null,
  }
  const accion = acciones[pestana]

  return (
    <VentanaFicha
      titulo={`Detalles de ${u?.nombre ?? 'usuario'}`}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...USUARIO}
          titulo={u?.nombre ?? 'Usuario'}
          subtitulo={u && [u.usuario, u.correo].filter(Boolean).join(' · ')}
          estado={u && <CambiarEstadoUsuario usuario={u} />}
          pestanas={pestanas}
          pestana={pestana}
          alElegir={setPestana}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            u &&
            accion && (
              <Button size="sm" variant="outline" onClick={() => setDialogo(accion.dialogo)}>
                <accion.icono /> {accion.texto}
              </Button>
            )
          }
        />
      }
      encima={
        u && (
          <>
            <DialogoUsuario usuario={u} abierto={dialogo === 'editar'} alCerrar={cerrarDialogo} />
            <DialogoRestablecer usuario={u} abierto={dialogo === 'restablecer'} alCerrar={cerrarDialogo} />
            <DialogoAsignarRol usuario={u} abierto={dialogo === 'asignar'} alCerrar={cerrarDialogo} />
            <DialogoOtorgarPermiso usuario={u} abierto={dialogo === 'otorgar'} alCerrar={cerrarDialogo} />
          </>
        )
      }
    >
      {!u ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este usuario no existe.' : 'No se pudo cargar el usuario.'}
        </p>
      ) : pestana === 'roles' ? (
        <Roles usuario={u} />
      ) : pestana === 'excepcionales' ? (
        <Excepcionales usuarioId={u.id} />
      ) : (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
          <TarjetaCambio
            icono={ROL.icono}
            etiqueta="Roles"
            valor={[...new Set(u.asignaciones.map((a) => a.rol))].join(', ') || 'Sin roles'}
            detalle={u.asignaciones.length === 0 ? 'Solo verá la pantalla de inicio.' : u.asignaciones.length === 1 ? u.asignaciones[0].ambito_nombre : undefined}
            accion={
              u.asignaciones.length === 0
                ? { texto: 'Asignar', nombre: 'Asignar un rol', alPresionar: () => setDialogo('asignar') }
                : { texto: 'Ver', nombre: 'Ver sus roles', alPresionar: () => setPestana('roles') }
            }
          />
          <TarjetaCambio
            icono={KeyRound}
            etiqueta="Contraseña"
            valor={u.debe_cambiar_password ? 'Temporal' : 'Propia'}
            detalle={u.bloqueado ? 'Bloqueada por intentos fallidos.' : u.debe_cambiar_password ? 'La cambiará en su próximo acceso.' : 'La eligió el usuario.'}
            accion={
              // La propia se cambia sabiendo la actual; restablecerla dejaría fuera a quien la restablece.
              u.id === yo?.id
                ? { texto: 'Cambiar', nombre: 'Cambiar mi contraseña', alPresionar: () => navegar('/cambiar-password') }
                : { texto: 'Restablecer', nombre: 'Restablecer la contraseña', alPresionar: () => setDialogo('restablecer') }
            }
          />
          <GrupoDatos
            titulo="Datos"
            ancho
            datos={[
              ['Nombre', u.nombre],
              ['Usuario', u.usuario],
              ['Correo', u.correo],
              ['Último acceso', u.ultimo_acceso ? formatearFecha(u.ultimo_acceso) : 'Nunca'],
              ['Registrado', formatearFecha(u.creado_en)],
            ]}
          />
        </div>
      )}
    </VentanaFicha>
  )
}

function Roles({ usuario }: { usuario: UsuarioAdmin }) {
  const { quitar } = useAccionesUsuario(usuario.id)
  return (
    <ListaFicha vacio="Sin roles: solo verá la pantalla de inicio." mostrados={usuario.asignaciones.length}>
      {usuario.asignaciones.map((a) => (
        <FilaFicha
          key={a.id}
          {...ROL}
          nombre={a.rol}
          detalle={a.ambito_nombre}
          enlace={(className, contenido) => (
            <EnlaceDetalle clase="rol" id={a.rol_id} className={className}>
              {contenido}
            </EnlaceDetalle>
          )}
          accion={
            <Confirmacion
              disparador={<Button variant="ghost" size="icon-sm" className="text-muted-foreground hover:text-destructive" title="Quitar rol" aria-label={`Quitar ${a.rol}`} disabled={quitar.isPending} />}
              titulo="Quitar rol"
              descripcion={`Se quitará el rol ${a.rol} en ${a.ambito_nombre}.`}
              confirmar="Quitar"
              peligroso
              alConfirmar={() =>
                quitar.mutate(a.id, { onSuccess: () => toast.success('Rol quitado.'), onError: (e) => toast.error(mensajeError(e)) })
              }
            >
              <Trash2 />
            </Confirmacion>
          }
        />
      ))}
    </ListaFicha>
  )
}

function Excepcionales({ usuarioId }: { usuarioId: number }) {
  const { data, isPending, isError } = usePermisosExcepcionales({ buscar: '', estado: 'todos', usuario_id: usuarioId, page: 1 })
  return (
    <ListaFicha
      cargando={isPending}
      error={isError}
      vacio="No tiene permisos temporales."
      mostrados={data?.data.length ?? 0}
      total={data?.meta.total}
    >
      {data?.data.map((p) => (
        <FilaFicha
          key={p.id}
          {...EXCEPCIONAL}
          nombre={p.permiso.nombre}
          detalle={`${p.ambito_nombre} · hasta ${formatearFecha(p.finaliza_en)}`}
          estado={<EtiquetaPermiso estado={p.estado} />}
          enlace={(className, contenido) => (
            <EnlaceDetalle clase="permiso" id={p.id} className={className}>
              {contenido}
            </EnlaceDetalle>
          )}
        />
      ))}
    </ListaFicha>
  )
}
