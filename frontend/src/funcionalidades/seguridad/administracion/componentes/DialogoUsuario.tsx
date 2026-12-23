import { useState, type ChangeEvent } from 'react'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { useDetalle } from '@/hooks/useDetalle'
import { CampoFormulario } from '../../componentes/CampoFormulario'
import { leerErrores } from '../../errores'
import { useAccionesUsuario, useCrearUsuario } from '../hooks'
import type { PasswordEntregada, UsuarioAdmin } from '../tipos'
import { EntregaPassword } from './EntregaPassword'

interface Props {
  abierto: boolean
  /** Sin usuario: se registra uno nuevo. */
  usuario?: UsuarioAdmin
  alCerrar: () => void
}

/** Al registrar, la misma ventana muestra la contraseña temporal que generó el sistema. */
export function DialogoUsuario({ abierto, usuario, alCerrar }: Props) {
  const { abrir } = useDetalle()
  const [entrega, setEntrega] = useState<PasswordEntregada | null>(null)

  function cerrar() {
    alCerrar()
    if (!entrega) return
    setEntrega(null)
    // Sin rol no puede hacer nada: se abren sus detalles para asignárselo.
    abrir('usuario', entrega.usuario.id)
  }

  return (
    <DialogoFormulario abierto={abierto} alCerrar={cerrar}>
      {entrega ? (
        <EntregaPassword titulo="Usuario registrado" entrega={entrega} terminar="Continuar con su rol" alTerminar={cerrar} />
      ) : (
        <Campos usuario={usuario} alRegistrar={setEntrega} alCerrar={cerrar} />
      )}
    </DialogoFormulario>
  )
}

function Campos({ usuario, alRegistrar, alCerrar }: Omit<Props, 'abierto'> & { alRegistrar: (entrega: PasswordEntregada) => void }) {
  const [datos, setDatos] = useState({ nombre: usuario?.nombre ?? '', usuario: usuario?.usuario ?? '', correo: usuario?.correo ?? '' })
  const creacion = useCrearUsuario()
  const { actualizar } = useAccionesUsuario(usuario?.id ?? 0)
  const guardado = usuario ? actualizar : creacion
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const campo = (c: keyof typeof datos) => ({
    value: datos[c],
    error: errores?.campos[c],
    onChange: (e: ChangeEvent<HTMLInputElement>) => setDatos((d) => ({ ...d, [c]: e.target.value })),
  })

  function guardar() {
    if (usuario) {
      actualizar.mutate(datos, {
        onSuccess: () => {
          toast.success('Datos guardados.')
          alCerrar()
        },
      })
    } else {
      creacion.mutate(datos, { onSuccess: alRegistrar })
    }
  }

  return (
    <Formulario
      id="form-usuario"
      titulo={usuario ? 'Editar usuario' : 'Registrar usuario'}
      descripcion={usuario ? usuario.nombre : 'El sistema genera su contraseña temporal y la muestra al registrar.'}
      enviar={usuario ? 'Guardar' : 'Registrar'}
      deshabilitado={guardado.isPending}
      error={errores?.general}
      alEnviar={guardar}
      alCerrar={alCerrar}
    >
      <CampoFormulario id="nombre" etiqueta="Nombre completo" autoFocus {...campo('nombre')} />
      <CampoFormulario id="usuario" etiqueta="Usuario" autoComplete="off" {...campo('usuario')} />
      <CampoFormulario id="correo" etiqueta="Correo (opcional)" type="email" {...campo('correo')} />
    </Formulario>
  )
}
