import { toast } from 'sonner'
import { BotonEstado } from '@/componentes/comunes/BotonEstado'
import { Pildora } from '@/componentes/comunes/Pildora'
import { mensajeError } from '../../errores'
import { useSesion } from '../../hooks/useSesion'
import { useAccionesUsuario } from '../hooks'
import type { UsuarioAdmin } from '../tipos'

const EtiquetaActivo = ({ activo }: { activo: boolean }) => <Pildora tono={activo ? 'verde' : 'gris'}>{activo ? 'Activo' : 'Inactivo'}</Pildora>

/** En la lista: activo o inactivo y, si es el caso, bloqueado o sin haber cambiado su contraseña temporal. */
export function EstadoUsuario({ usuario }: { usuario: UsuarioAdmin }) {
  return (
    <div className="flex flex-wrap gap-1">
      <EtiquetaActivo activo={usuario.activo} />
      <AvisosUsuario usuario={usuario} />
    </div>
  )
}

function AvisosUsuario({ usuario }: { usuario: UsuarioAdmin }) {
  return (
    <>
      {usuario.bloqueado && <Pildora tono="rojo">Bloqueado</Pildora>}
      {usuario.activo && usuario.debe_cambiar_password && <Pildora tono="ambar">Contraseña temporal</Pildora>}
    </>
  )
}

/** En los detalles: el estado se presiona para activar o desactivar la cuenta. Nadie desactiva la propia. */
export function CambiarEstadoUsuario({ usuario }: { usuario: UsuarioAdmin }) {
  const { usuario: yo } = useSesion()
  const { activar, desactivar } = useAccionesUsuario(usuario.id)
  if (usuario.id === yo?.id) return <EstadoUsuario usuario={usuario} />
  const cambio = usuario.activo ? desactivar : activar

  return (
    <div className="flex flex-wrap items-center gap-1">
      <BotonEstado
        estado={usuario.activo ? 'Activo' : 'Inactivo'}
        verbo={usuario.activo ? 'Desactivar' : 'Activar'}
        nombre={usuario.nombre}
        descripcion={
          usuario.activo
            ? 'No podrá iniciar sesión y sus sesiones abiertas se cerrarán. Su historial se conserva.'
            : 'Podrá iniciar sesión otra vez, con los roles que tiene asignados.'
        }
        peligroso={usuario.activo}
        deshabilitado={cambio.isPending}
        alConfirmar={() =>
          cambio.mutate(undefined, {
            onSuccess: () => toast.success(`«${usuario.nombre}»: ${usuario.activo ? 'inactivo' : 'activo'}.`),
            onError: (e) => toast.error(mensajeError(e)),
          })
        }
      >
        <EtiquetaActivo activo={usuario.activo} />
      </BotonEstado>
      <AvisosUsuario usuario={usuario} />
    </div>
  )
}
