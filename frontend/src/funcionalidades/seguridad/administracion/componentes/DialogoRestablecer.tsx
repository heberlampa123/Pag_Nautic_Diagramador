import { useState } from 'react'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { mensajeError } from '../../errores'
import { useAccionesUsuario } from '../hooks'
import type { PasswordEntregada, UsuarioAdmin } from '../tipos'
import { EntregaPassword } from './EntregaPassword'

interface Props {
  usuario: UsuarioAdmin
  abierto: boolean
  alCerrar: () => void
}

/** El sistema genera otra contraseña temporal; el usuario la cambia al entrar (RN-20). */
export function DialogoRestablecer({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar}>
      <Contenido {...props} />
    </DialogoFormulario>
  )
}

function Contenido({ usuario, alCerrar }: Omit<Props, 'abierto'>) {
  const { restablecer } = useAccionesUsuario(usuario.id)
  const [entrega, setEntrega] = useState<PasswordEntregada | null>(null)

  if (entrega) return <EntregaPassword titulo="Contraseña restablecida" entrega={entrega} terminar="Listo" alTerminar={alCerrar} />
  return (
    <Formulario
      id="form-restablecer"
      titulo="Restablecer contraseña"
      descripcion={`El sistema generará una contraseña temporal para ${usuario.nombre}. La que usa ahora dejará de servir.${usuario.bloqueado ? ' También se quitará el bloqueo por intentos fallidos.' : ''}`}
      enviar={restablecer.isPending ? 'Generando…' : 'Restablecer'}
      deshabilitado={restablecer.isPending}
      error={restablecer.error && mensajeError(restablecer.error)}
      alEnviar={() => restablecer.mutate(undefined, { onSuccess: setEntrega })}
      alCerrar={alCerrar}
    >
      {null}
    </Formulario>
  )
}
